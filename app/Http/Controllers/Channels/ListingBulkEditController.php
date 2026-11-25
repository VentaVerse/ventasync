<?php

namespace App\Http\Controllers\Channels;

use App\Channels\Push\PushLock;
use App\Channels\Listings\AddToStore;
use App\Channels\Listings\Bulk\BulkChange;
use App\Channels\Listings\Bulk\BulkEdit;
use App\Channels\Listings\Bulk\BulkField;
use App\Channels\Listings\Bulk\ListingFields;
use App\Channels\Listings\Bulk\ListingSelection;
use App\Channels\Listings\ListingStore;
use App\Http\Controllers\Controller;
use App\Http\Requests\Channels\BulkEditRequest;
use App\Models\AutomationRun;
use App\Models\DescriptionTemplate;
use App\Models\WatermarkTemplate;
use App\Services\AutomationRunner;
use App\Support\BackTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

abstract class ListingBulkEditController extends Controller
{
    public const SHOWN_ROWS = 50;

    protected const INLINE_SECONDS = 20;

    protected const LOCK_SECONDS = 600;

    private const PRICE_SUBJECT = 'listings:price';

    private const SEND_SUBJECT = 'listings:send';

    public const SEND_RUNNING = 'A send is already running for this store.';

    abstract protected function channel(): string;

    abstract protected function fields(): ListingFields;

    abstract protected function listingModel(): string;

    abstract protected function productsUrl(): string;

    abstract protected function storeName(): string;

    abstract protected function connected(): bool;

    abstract protected function pricePush(array $units): array;

    abstract protected function sendAction(int $productId): array;

    abstract protected function productsSource(): \App\Channels\Listings\ProductsSource;

    protected function storeExists(): bool
    {
        return true;
    }

    protected function controls(): array
    {
        return [];
    }

    protected function brandValue(string $op, array $input): mixed
    {
        if ($op === 'none') {
            return null;
        }
        $id = (int) ($input['value'] ?? 0);

        return $id > 0 ? $id : $this->refuse('brand', 'Pick a brand from the list.');
    }

    protected function sendChunk(): int
    {
        return 3;
    }

    protected function storeId(): int
    {
        return ListingStore::id($this->channel());
    }

    public function preview(BulkEditRequest $request)
    {
        abort_unless($this->storeExists(), 404);
        $back = $this->backTo($request);
        try {
            $productIds = $this->selection($request);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                throw $e;
            }

            return redirect($back)->with('error', collect($e->errors())->flatten()->first());
        }
        if ($productIds === []) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'No products selected.'], 422);
            }

            return redirect($back)->with('error', 'No products selected.');
        }

        $fields = $this->fields();
        $changes = $this->changes($request, $fields);
        $preview = $changes === [] ? null : app(BulkEdit::class)->preview($fields, $changes, $productIds);
        $data = $this->previewData($fields, $changes, $preview);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'html' => view('channels.bulk-edit._preview', $data + ['storeName' => $this->storeName()])->render(),
                'below_cost' => count($preview['below_cost'] ?? []),
                'changes' => (int) ($preview['changes'] ?? 0),
                'markup_only' => array_map(fn (BulkChange $c) => $c->field, $changes) === [BulkField::MARKUP],
                'dock' => $data['dock'],
            ]);
        }

        return view('channels.bulk-edit.edit', $data + $this->pageData($fields, $productIds, $back));
    }

    public function added(Request $request)
    {
        abort_unless($this->storeExists(), 404);
        $token = $request->query('added');
        $productIds = AddToStore::recall($this->channel(), $this->storeId(), is_string($token) ? $token : '');
        if ($productIds === null || $productIds === []) {
            return redirect($this->productsUrl())->with('error', 'That list of added products is no longer open. Pick them on the Products page.');
        }

        $fields = $this->fields();
        $focus = AddToStore::hasCategory($this->channel(), $this->storeId()) ? BulkField::CATEGORY : null;

        return view('channels.bulk-edit.edit', $this->previewData($fields, [], null)
            + $this->pageData($fields, $productIds, $this->productsUrl())
            + ['focus' => $focus]);
    }

    public function apply(BulkEditRequest $request)
    {
        abort_unless($this->storeExists(), 404);
        $back = $this->backTo($request);
        $productIds = $this->selection($request);
        if ($productIds === []) {
            throw ValidationException::withMessages(['product_ids' => 'No products selected.']);
        }
        $fields = $this->fields();
        $changes = $this->changes($request, $fields);
        if ($changes === []) {
            throw ValidationException::withMessages(['changes' => 'Tick at least one field to change.']);
        }

        $edit = app(BulkEdit::class);
        $preview = $edit->preview($fields, $changes, $productIds);
        if ($preview['below_cost'] !== [] && ! $request->boolean('accept_below_cost')) {
            $n = count($preview['below_cost']);
            throw ValidationException::withMessages(['accept_below_cost' => $n . ' ' . ($n === 1 ? 'listing would sell' : 'listings would sell') . ' under cost. Tick Save the ' . $n . ' under cost too to save ' . ($n === 1 ? 'it' : 'them') . ' anyway.']);
        }

        $result = $edit->apply($fields, $changes, $productIds, $this->channel());
        $listed = count($productIds) - count($preview['missing']);
        $saved = $this->savedSentence($result->changed, max(0, $listed - $result->changed), count($preview['missing']));

        $wantsSend = $request->boolean('send') && ! $request->boolean('save_only');
        $run = null;
        $tone = 'status';
        if ($wantsSend && $result->productIds !== []) {
            if ($this->connected()) {
                $run = $this->beginSend($result->markupOnly, $result->productIds);
                if ($run === null) {
                    $saved .= ' Nothing was sent. ' . self::SEND_RUNNING;
                    $tone = 'warning';
                } else {
                    session()->put($this->savedKey((int) $run->id), $saved);
                }
            } else {
                $saved .= ' Nothing was sent: ' . $this->storeName() . ' is not connected.';
            }
        }

        if ($request->expectsJson()) {
            if ($run === null) {
                session()->flash($tone, $saved);
            }

            return response()->json([
                'ok' => true,
                'message' => $saved,
                'redirect' => $back,
                'run' => $run?->toState(),
                'step_url' => $run ? $this->to('bulk_send_step', ['run' => $run->id]) : null,
                'stop_url' => $run ? $this->to('bulk_send_stop', ['run' => $run->id]) : null,
                'title' => $run ? 'Sending to ' . $this->storeName() : null,
            ]);
        }

        if ($run !== null) {
            $started = microtime(true);
            while ($run->status === AutomationRun::RUNNING && microtime(true) - $started < static::INLINE_SECONDS) {
                $walked = $this->walk($run);
                if ($walked === null) {
                    break;
                }
                $run = $walked;
            }
            $this->stopHeld($run);

            return redirect($back);
        }

        return redirect($back)->with($tone, $saved);
    }

    public function sendStep(Request $request): JsonResponse
    {
        $run = $this->walk($this->ownRun($request));

        return $run === null ? $this->busyJson() : $this->runJson($run);
    }

    public function sendStop(Request $request): JsonResponse
    {
        $run = $this->ownRun($request);
        $lock = Cache::lock(self::lockKey((int) $run->id), static::LOCK_SECONDS);
        if (! $lock->get()) {
            return $this->busyJson();
        }
        try {
            $run->refresh();
            if ($run->status === AutomationRun::RUNNING) {
                app(AutomationRunner::class)->stop($run);
                $this->finishFlash($run->refresh());
            }
        } finally {
            $lock->release();
        }

        return $this->runJson($run);
    }

    private function stopHeld(AutomationRun $run): void
    {
        $lock = Cache::lock(self::lockKey((int) $run->id), static::LOCK_SECONDS);
        if (! $lock->get()) {
            return;
        }
        try {
            $run->refresh();
            if ($run->status === AutomationRun::RUNNING) {
                app(AutomationRunner::class)->stop($run);
                $this->finishFlash($run->refresh());
            }
        } finally {
            $lock->release();
        }
    }

    public static function lockKey(int $runId): string
    {
        return 'bulk-send-run:' . $runId;
    }

    private function busyJson(): JsonResponse
    {
        return response()->json(['ok' => false, 'busy' => true, 'message' => 'The previous step is still sending.'], 423);
    }

    private function walk(AutomationRun $run): ?AutomationRun
    {
        $lock = Cache::lock(self::lockKey((int) $run->id), static::LOCK_SECONDS);
        if (! $lock->get()) {
            return null;
        }
        try {
            $run->refresh();
            $price = $run->subject === self::PRICE_SUBJECT;
            $storeId = (int) $run->store_id;
            $run = app(AutomationRunner::class)->stepWith($run, function (array $units) use ($price, $storeId) {
                if ($price) {
                    return $this->pricePush(array_map(fn ($pid) => $storeId . ':' . (int) $pid, $units));
                }

                return $this->sendUnits(array_map('intval', $units));
            }, $price ? AutomationRunner::CHUNK : max(1, $this->sendChunk()));
            if ($run->status !== AutomationRun::RUNNING) {
                $this->finishFlash($run);
            }
        } finally {
            $lock->release();
        }

        return $run;
    }

    private function sendUnits(array $productIds): array
    {
        $ok = 0;
        $failed = 0;
        $skipped = 0;
        $notes = [];
        foreach ($productIds as $pid) {
            $answer = PushLock::run($this->channel(), $this->storeId(), $pid, fn () => $this->sendOne($pid), fn () => ['ok' => false, 'busy' => true, 'message' => PushLock::BUSY]);
            if (! empty($answer['busy'])) {
                $skipped++;
            } elseif ($answer['ok']) {
                $ok++;
            } else {
                $failed++;
                if ($answer['message'] !== '') {
                    $notes[] = $answer['message'];
                }
            }
        }

        if ($skipped > 0) {
            array_unshift($notes, $skipped . ' skipped: ' . PushLock::BUSY);
        }

        return ['ok' => $ok, 'failed' => $failed, 'note' => implode('; ', array_slice(array_values(array_unique($notes)), 0, 2))];
    }

    protected function sendOne(int $productId): array
    {
        [$class, $method, $params] = $this->sendAction($productId) + [2 => []];
        $sub = Request::create(url()->current(), 'POST', ['product_ids' => [$productId]]);
        $sub->setUserResolver(fn () => auth()->user());
        $sub->setLaravelSession(session()->driver());
        foreach (['status', 'warning', 'error'] as $key) {
            session()->forget($key);
        }
        app()->call([app($class), $method], ['request' => $sub] + $params);
        $answer = ['ok' => false, 'message' => 'It gave no answer.'];
        foreach (['error', 'warning', 'status'] as $key) {
            if (session()->has($key)) {
                $answer = ['ok' => $key !== 'error', 'message' => trim((string) session()->pull($key))];
                break;
            }
        }
        foreach (['status', 'warning', 'error'] as $key) {
            session()->forget($key);
        }

        return $answer;
    }

    private function beginSend(bool $markupOnly, array $productIds): ?AutomationRun
    {
        return app(AutomationRunner::class)->beginWork(
            $this->channel(),
            $this->storeId(),
            $markupOnly ? self::PRICE_SUBJECT : self::SEND_SUBJECT,
            array_values(array_map('intval', $productIds)),
        );
    }

    private function finishFlash(AutomationRun $run): void
    {
        $key = $this->savedKey((int) $run->id);
        $saved = (string) session()->pull($key, '');
        $ok = (int) $run->ok;
        $failed = (int) $run->failed + ($run->status === AutomationRun::FAILED ? max(0, (int) $run->total - (int) $run->done) : 0);
        $left = $run->status === AutomationRun::STOPPED ? max(0, (int) $run->total - (int) $run->done) : 0;
        $parts = [$saved];
        if ($ok > 0) {
            $parts[] = 'Sent ' . $ok . ' to ' . $this->storeName() . '.';
        }
        if ($failed > 0) {
            $parts[] = $failed . ' not sent' . ($run->last_error ? ': ' . rtrim((string) $run->last_error, '. ') . '.' : '. Each one shows why on its error line.');
        }
        if ($left > 0) {
            $parts[] = $left . ' not sent yet: send them from the Products page.';
        }
        session()->flash($failed > 0 || $left > 0 ? 'warning' : 'status', trim(implode(' ', array_filter($parts))));
    }

    private function runJson(AutomationRun $run): JsonResponse
    {
        $run->refresh();
        $ok = (int) $run->ok;
        $outcome = $run->status === AutomationRun::RUNNING
            ? $run->done . ' of ' . $run->total . ' done'
            : ($run->status === AutomationRun::FAILED ? (string) $run->last_error
                : 'Sent ' . $ok . ' of ' . $run->total . ($run->failed > 0 ? '. ' . $run->failed . ' not sent.' : '.'));

        return response()->json(['ok' => true, 'run' => $run->toState(), 'outcome' => $outcome]);
    }

    private function ownRun(Request $request): AutomationRun
    {
        abort_unless($this->storeExists(), 404);

        return AutomationRun::query()
            ->whereKey((int) $request->route('run'))
            ->whereNull('scheduled_job_id')
            ->where('extension', $this->channel())
            ->where('store_id', $this->storeId())
            ->whereIn('subject', [self::PRICE_SUBJECT, self::SEND_SUBJECT])
            ->where('user_id', auth()->id())
            ->firstOrFail();
    }

    private function savedKey(int $runId): string
    {
        return 'bulk_edit.saved.' . $this->channel() . '.' . $runId;
    }

    private function savedSentence(int $changed, int $already, int $missing): string
    {
        $parts = [$changed === 0
            ? 'Nothing changed.'
            : 'Updated ' . number_format($changed) . ' ' . ($changed === 1 ? 'listing' : 'listings') . '.'];
        if ($already > 0) {
            $parts[] = number_format($already) . ' already had it.';
        }
        if ($missing > 0) {
            $parts[] = number_format($missing) . ' ' . ($missing === 1 ? 'product is' : 'products are') . ' not on this store.';
        }

        return implode(' ', $parts);
    }

    private function selection(BulkEditRequest $request): array
    {
        if ($request->boolean('all_matching')) {
            $source = $this->productsSource();
            ListingSelection::refuseUnsupported($request->all(), $source);

            return ListingSelection::ids($source, $request->filters());
        }
        $ids = $request->postedIds();
        if (count($ids) > ListingSelection::MAX) {
            throw ValidationException::withMessages(['product_ids' => 'Pick up to ' . number_format(ListingSelection::MAX) . ' products at a time.']);
        }

        return $ids;
    }

    private function changes(BulkEditRequest $request, ListingFields $fields): array
    {
        $input = (array) $request->input('changes', []);
        $out = [];
        $keys = [];
        foreach ($fields->fields() as $field) {
            $keys[] = $field->key;
        }
        foreach ($keys as $key) {
            $in = $input[$key] ?? null;
            if (! is_array($in) || (string) ($in['on'] ?? '') !== '1') {
                continue;
            }
            $value = $in['value'] ?? null;
            $out[] = match ($key) {
                BulkField::MARKUP => $this->markupChange($in),
                BulkField::CATEGORY => new BulkChange($key, BulkChange::SET, is_scalar($value) && trim((string) $value) !== ''
                    ? trim((string) $value)
                    : $this->refuse('category', 'Pick a category.')),
                BulkField::BRAND => $this->brandChange($in),
                'couriers' => new BulkChange($key, BulkChange::SET, is_array($value) && $value !== []
                    ? array_values(array_unique(array_map('intval', $value)))
                    : $this->refuse('couriers', 'Pick at least one courier.')),
                default => new BulkChange($key, BulkChange::SET, $this->templateId($key, $value)),
            };
        }

        $category = collect($out)->first(fn (BulkChange $c) => $c->field === BulkField::CATEGORY);
        if ($category !== null && $fields->hasAnswers()) {
            $known = $fields->categoryAttributeKeys((string) $category->value);
            $known = $known === null ? null : array_flip(array_map('strval', $known));
            foreach ((array) $request->input('attributes', []) as $name => $answer) {
                $name = trim((string) $name);
                if ($name === '' || strlen($name) > 128) {
                    continue;
                }
                if (str_starts_with($name, '__') || ($known !== null && ! isset($known[$name]))) {
                    $this->refuse('attributes', 'An attribute is not one this category asks for.');
                }
                if (is_array($answer)) {
                    $answer = array_values(array_filter(array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', $answer), fn ($v) => $v !== ''));
                    if ($answer === []) {
                        continue;
                    }
                } else {
                    $answer = is_scalar($answer) ? trim((string) $answer) : '';
                    if ($answer === '' || str_starts_with($answer, '__map:')) {
                        continue;
                    }
                }
                $out[] = new BulkChange('attr:' . $name, BulkChange::SET, $answer);
            }
        }

        return $out;
    }

    private function templateId(string $key, mixed $value): ?int
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        if (! is_scalar($value) || ! preg_match('/^[1-9][0-9]{0,18}$/', trim((string) $value))) {
            $this->refuse($key, 'That choice is not one this store has.');
        }

        return (int) $value;
    }

    private function markupChange(array $in): BulkChange
    {
        $op = (string) ($in['op'] ?? BulkChange::SET);
        if (! in_array($op, [BulkChange::SET, BulkChange::ADD_POINTS, BulkChange::SET_FIXED], true)) {
            $this->refuse('markup', 'Pick how to change the markup.');
        }
        $value = $in['value'] ?? null;
        if (is_array($value)) {
            $this->refuse('markup', 'Markup must be a number.');
        }
        if ($value === null || trim((string) $value) === '') {
            if ($op === BulkChange::ADD_POINTS) {
                $this->refuse('markup', 'Type how many points to add.');
            }

            return new BulkChange(BulkField::MARKUP, $op, null);
        }
        if (! is_numeric(trim((string) $value))) {
            $this->refuse('markup', 'Markup must be a number.');
        }

        return new BulkChange(BulkField::MARKUP, $op, (float) $value);
    }

    private function brandChange(array $in): BulkChange
    {
        $op = (string) ($in['op'] ?? 'set');

        return match ($op) {
            BulkChange::CATALOG_BRAND => new BulkChange(BulkField::BRAND, BulkChange::CATALOG_BRAND, null),
            'none', BulkChange::SET => new BulkChange(BulkField::BRAND, BulkChange::SET, $this->brandValue($op, $in)),
            default => $this->refuse('brand', 'Pick a brand.'),
        };
    }

    protected function refuse(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }

    private function previewData(ListingFields $fields, array $changes, ?array $preview): array
    {
        $labels = [];
        foreach ($fields->fields() as $field) {
            $labels[$field->key] = $field->label;
        }
        $keys = array_map(fn (BulkChange $c) => $c->field, $changes);
        $warnings = [];
        if ($preview !== null && in_array(BulkField::CATEGORY, $keys, true)) {
            if ($fields->brandNeedsCategory() && ! in_array(BulkField::BRAND, $keys, true) && isset($labels[BulkField::BRAND])) {
                $warnings[] = 'The brand on these listings is left as is, and it may not be offered in the new category. Check the brand before you send.';
            }
            $category = null;
            foreach ($changes as $c) {
                if ($c->field === BulkField::CATEGORY) {
                    $category = (string) $c->value;
                }
            }
            if ($fields->hasAnswers() && $category !== null && $fields->categoryAttributeKeys($category) === null) {
                $warnings[] = 'The attribute list for this category is not loaded, so every answer is kept.';
            }
        }

        $rows = [];
        if ($preview !== null) {
            $rows = $preview['rows'];
            usort($rows, fn ($a, $b) => [! $a['below_cost'], ! $a['changed']] <=> [! $b['below_cost'], ! $b['changed']]);
            $rows = array_slice($rows, 0, self::SHOWN_ROWS);
        }

        return [
            'preview' => $preview,
            'dock' => $this->dock($preview),
            'previewRows' => $rows,
            'changedKeys' => array_values(array_filter($keys, fn ($k) => ! str_starts_with($k, 'attr:'))),
            'answerCount' => count(array_filter($keys, fn ($k) => str_starts_with($k, 'attr:'))),
            'labels' => $labels,
            'warnings' => $warnings,
            'droppedTotal' => array_sum($preview['answers_dropped'] ?? []),
        ];
    }

    private function dock(?array $preview): string
    {
        if ($preview === null) {
            return 'Tick a field to see what changes';
        }
        $n = (int) $preview['changes'];
        $text = number_format($n) . ' ' . ($n === 1 ? 'listing changes' : 'listings change');
        $prices = [];
        foreach ($preview['rows'] as $r) {
            if ($r['changed']) {
                $prices[] = (float) $r['price_after']['min'];
                $prices[] = (float) $r['price_after']['max'];
            }
        }
        if ($prices !== []) {
            $low = min($prices);
            $high = max($prices);
            $text .= ', ' . \App\Support\Money::base($low) . (abs($high - $low) >= 0.005 ? ' to ' . \App\Support\Money::base($high) : '');
        }
        $below = count($preview['below_cost']);

        return $text . ($below > 0 ? ', ' . number_format($below) . ' under cost' : '');
    }

    private function pageData(ListingFields $fields, array $productIds, string $back): array
    {
        $channel = $this->channel();
        $storeId = $this->storeId();
        $now = $this->currentValues($fields, $productIds);
        $templates = DescriptionTemplate::forStore($channel, $storeId)->map(fn ($t) => ['id' => (int) $t->id, 'name' => (string) $t->name])->all();
        $field = [];
        foreach ($fields->fields() as $f) {
            $field[$f->key] = ['key' => $f->key, 'label' => $f->label, 'now' => $now['fields'][$f->key] ?? ''];
        }
        $field = array_intersect_key($field, [BulkField::MARKUP => true]) + $field;
        if (isset($field['watermark'])) {
            $field['watermark']['options'] = WatermarkTemplate::ofStore($channel, $storeId)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($w) => ['id' => (int) $w->id, 'name' => (string) $w->name])->all();
        }
        foreach (['description_prefix', 'description_suffix'] as $key) {
            if (isset($field[$key])) {
                $field[$key]['options'] = $templates;
            }
        }

        return [
            'channel' => $channel,
            'channelName' => $this->channelName(),
            'storeName' => $this->storeName(),
            'storeId' => $storeId,
            'fieldRows' => $field,
            'controls' => $this->controls() + ['sharedCategory' => $now['sharedCategory']],
            'productIds' => $productIds,
            'listedCount' => $now['listed'],
            'missingCount' => count($productIds) - $now['listed'],
            'connected' => $this->connected(),
            'previewUrl' => $this->to('bulk_edit'),
            'applyUrl' => $this->to('bulk_apply'),
            'backUrl' => $back,
            'hasAnswers' => $fields->hasAnswers(),
            'currency' => \App\Support\Money::defaultSymbol(),
        ];
    }

    private function currentValues(ListingFields $fields, array $productIds): array
    {
        $byField = [];
        $listed = 0;
        $categories = [];
        $all = $fields->fields();
        foreach (array_chunk($productIds, BulkEdit::CHUNK) as $chunk) {
            foreach ($fields->load($chunk) as $listing) {
                $listed++;
                $categories[(string) ($fields->category($listing) ?? '')] = true;
                foreach ($all as $f) {
                    $shown = $f->show($f->read($listing));
                    $byField[$f->key][$shown] = ($byField[$f->key][$shown] ?? 0) + 1;
                }
            }
        }
        $out = [];
        foreach ($byField as $key => $counts) {
            arsort($counts);
            if (count($counts) === 1) {
                $out[$key] = (string) array_key_first($counts);
            } elseif ($key === BulkField::CATEGORY) {
                $out[$key] = 'Mixed: ' . count($counts) . ' categories';
            } elseif (count($counts) === 2) {
                $parts = [];
                foreach ($counts as $shown => $n) {
                    $parts[] = $shown . ' on ' . number_format($n);
                }
                $out[$key] = implode('; ', $parts);
            } else {
                $out[$key] = 'Mixed: ' . count($counts) . ' values';
            }
        }
        $shared = count($categories) === 1 ? (string) array_key_first($categories) : '';

        return ['fields' => $out, 'listed' => $listed, 'sharedCategory' => $shared];
    }

    private function backTo(Request $request): string
    {
        return BackTo::safe($request->input('_return'), $this->productsUrl());
    }

    private function channelName(): string
    {
        return app(\App\Channels\ChannelRegistry::class)->resolveChannelLabel($this->channel()) ?? \Illuminate\Support\Str::headline($this->channel());
    }

    protected function to(string $action, array $params = []): string
    {
        return route('ext.' . $this->channel() . '.listings.' . $action, ['store' => $this->storeId()] + $params);
    }
}
