<?php

namespace Extensions\Magento\Services\Magento;

use App\Support\ChannelStatusTone;
use Extensions\Magento\Models\MagentoOrder;
use Extensions\Magento\Models\MagentoStore;

final class MagentoOrderStatusWriter
{
    private array $done = [];

    public function __construct(private readonly MagentoClient $client, private readonly MagentoStore $store) {}

    public static function for(MagentoStore $store): self
    {
        return new self(MagentoClient::forStore($store), $store);
    }

    public function apply(MagentoOrder $order, string $status, string $tracking, string $note): ?string
    {
        $id = (int) $order->magento_order_id;
        $number = (string) ($order->magento_order_number ?: $id);
        $this->done = [];

        $refusal = $this->write($id, $number, strtolower(trim($status)), trim($tracking), trim($note));
        (new MagentoOrderSync($this->client, $this->store))->pullOne($id);

        return $refusal;
    }

    private function write(int $id, string $number, string $status, string $tracking, string $note): ?string
    {
        $read = $this->client->get('orders/' . $id);
        $raw = $read['body'] ?? null;
        if (! ($read['ok'] ?? false)) {
            return MagentoAnswer::text($read);
        }
        if (! is_array($raw) || (int) ($raw['entity_id'] ?? 0) !== $id) {
            return 'Magento did not return order ' . $number . '.';
        }
        $current = strtolower(trim((string) ($raw['status'] ?? '')));

        if ($current === 'holded' && $status !== 'holded') {
            $r = $this->client->post('orders/' . $id . '/unhold');
            if (! $r['ok'] || $r['body'] === false) {
                return 'Magento did not release the hold on order ' . $number . '.' . ($r['ok'] ? '' : ' ' . MagentoAnswer::text($r));
            }
            $this->done[] = 'Released the hold on ' . $this->store->store_name;
        }

        $refusal = match ($status) {
            'complete' => $this->complete($id, $number, $raw, $tracking),
            'canceled' => $this->action($id, 'cancel', 'the cancel', 'Canceled on ' . $this->store->store_name,
                'Magento would not cancel order ' . $number . ': an order that is invoiced or shipped is refunded with a credit memo in Magento.'),
            'holded' => $this->action($id, 'hold', 'the hold', 'Put on hold on ' . $this->store->store_name,
                'Magento would not put order ' . $number . ' on hold from ' . $this->label($current) . '.'),
            default => $this->statusComment($id, $status, $tracking, $note),
        };
        if ($refusal !== null) {
            return $refusal;
        }

        if ($note !== '' && in_array($status, ['complete', 'canceled', 'holded'], true)) {
            $r = $this->comment($id, ['comment' => $note, 'is_customer_notified' => 0, 'is_visible_on_front' => 1, 'parent_id' => $id]);
            if ($r !== null) {
                return $this->refused('the note', $r);
            }
        }

        return null;
    }

    private function complete(int $id, string $number, array $raw, string $tracking): ?string
    {
        $store = (string) $this->store->store_name;
        if ($this->hasUnshipped($raw)) {
            $body = ['notify' => $tracking !== '', 'appendComment' => false];
            if ($tracking !== '') {
                $body['tracks'] = [self::track($tracking)];
            }
            $r = $this->client->post('order/' . $id . '/ship', $body);
            if (! $r['ok']) {
                return $this->refused('the shipment', MagentoAnswer::text($r));
            }
            $this->done[] = 'Shipped on ' . $store . ($tracking !== '' ? ' with tracking ' . $tracking : '');
        } elseif ($tracking !== '') {
            $refusal = $this->addTrack($id, $number, $tracking);
            if ($refusal !== null) {
                return $refusal;
            }
        }

        if ((float) ($raw['base_total_invoiced'] ?? 0) < (float) ($raw['base_grand_total'] ?? 0) - 0.005) {
            $r = $this->client->post('order/' . $id . '/invoice', ['capture' => false, 'notify' => false]);
            if (! $r['ok']) {
                return $this->refused('the invoice', MagentoAnswer::text($r));
            }
            $this->done[] = 'Invoiced on ' . $store;
        }

        return null;
    }

    private function addTrack(int $id, string $number, string $tracking): ?string
    {
        $r = $this->client->get('shipments', MagentoClient::search([['order_id', $id, 'eq']], 1, 50));
        if (! $r['ok'] || ! is_array($r['body'])) {
            return $this->refused('the tracking number', MagentoAnswer::text($r));
        }
        $latest = 0;
        foreach (is_array($r['body']['items'] ?? null) ? $r['body']['items'] : [] as $shipment) {
            if (! is_array($shipment)) {
                continue;
            }
            foreach (is_array($shipment['tracks'] ?? null) ? $shipment['tracks'] : [] as $track) {
                if (is_array($track) && trim((string) ($track['track_number'] ?? '')) === $tracking) {
                    return null;
                }
            }
            $latest = max($latest, (int) ($shipment['entity_id'] ?? 0));
        }
        if ($latest <= 0) {
            return $this->refused('the tracking number', 'Magento has no shipment on order ' . $number . ' to add tracking number ' . $tracking . ' to.');
        }
        $r = $this->client->post('shipment/track', ['entity' => ['order_id' => $id, 'parent_id' => $latest] + self::track($tracking)]);
        if (! $r['ok']) {
            return $this->refused('the tracking number', MagentoAnswer::text($r));
        }
        $this->done[] = 'Added tracking ' . $tracking . ' to the shipment on ' . $this->store->store_name;

        return null;
    }

    private function action(int $id, string $verb, string $noun, string $doneText, string $declined): ?string
    {
        $r = $this->client->post('orders/' . $id . '/' . $verb);
        if (! $r['ok']) {
            return $this->refused($noun, MagentoAnswer::text($r));
        }
        if ($r['body'] === false) {
            return $this->refused($noun, $declined);
        }
        $this->done[] = $doneText;

        return null;
    }

    private function statusComment(int $id, string $status, string $tracking, string $note): ?string
    {
        $text = $note !== '' ? $note : 'Status set to ' . $this->label($status) . ' by VentaSync.';
        if ($tracking !== '') {
            $text .= ' Tracking number: ' . $tracking . '.';
        }
        $r = $this->comment($id, [
            'comment' => $text, 'is_customer_notified' => 0, 'is_visible_on_front' => 0, 'parent_id' => $id, 'status' => $status,
        ]);

        return $r === null ? null : $this->refused('the status change', $r);
    }

    private function comment(int $id, array $history): ?string
    {
        $r = $this->client->post('orders/' . $id . '/comments', ['statusHistory' => $history]);
        if (! $r['ok']) {
            return MagentoAnswer::text($r);
        }

        return $r['body'] === false ? 'Magento did not add the comment.' : null;
    }

    private function hasUnshipped(array $raw): bool
    {
        foreach (is_array($raw['items'] ?? null) ? $raw['items'] : [] as $item) {
            if (! is_array($item) || ($item['parent_item_id'] ?? null) !== null) {
                continue;
            }
            $left = (float) ($item['qty_ordered'] ?? 0) - (float) ($item['qty_shipped'] ?? 0)
                - (float) ($item['qty_canceled'] ?? 0) - (float) ($item['qty_refunded'] ?? 0);
            if ($left > 0.0001) {
                return true;
            }
        }

        return false;
    }

    private function refused(string $what, string $text): string
    {
        if ($this->done === []) {
            return $text;
        }
        $steps = $this->done;
        $first = array_shift($steps);
        $steps = array_map('lcfirst', $steps);

        return implode(' and ', array_merge([$first], $steps)) . ', but ' . $what . ' was refused: ' . $text;
    }

    private function label(string $status): string
    {
        return ChannelStatusTone::labelFor('magento.orders', $status);
    }

    private static function track(string $number): array
    {
        return ['track_number' => $number, 'title' => 'Tracking', 'carrier_code' => 'custom'];
    }
}
