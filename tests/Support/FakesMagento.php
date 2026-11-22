<?php

namespace Tests\Support;

use Closure;
use Extensions\Magento\Models\MagentoStore;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

trait FakesMagento
{
    protected array $magentoCalls = [];

    protected array $magentoAnswers = [];

    protected function fakeMagento(): void
    {
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $url = $request->url();
            if (preg_match('#/magento_version$#', $url)) {
                return Http::response('Magento/2.4.9', 200);
            }
            if (! preg_match('#/rest/([^/]+)/V1/([^?]*)(?:\?(.*))?$#', $url, $m)) {
                return Http::response(['message' => 'unexpected ' . $request->method() . ' ' . $url], 418);
            }
            $query = [];
            parse_str($m[3] ?? '', $query);
            $body = json_decode($request->body(), true);
            $body = is_array($body) ? $body : [];
            $method = strtoupper($request->method());
            $path = $m[2];
            $this->magentoCalls[] = ['method' => $method, 'scope' => rawurldecode($m[1]), 'path' => $path, 'query' => $query, 'body' => $body];

            $answer = $this->magentoAnswers[$method . ' ' . $path] ?? null;
            if ($answer instanceof Closure) {
                $answer = $answer($query, $body);
            }
            if ($answer === null) {
                return Http::response(['message' => 'unexpected ' . $method . ' ' . $path], 418);
            }
            if (is_array($answer) && count($answer) === 2 && array_key_exists(0, $answer) && is_int($answer[0])) {
                return Http::response($answer[1], $answer[0]);
            }

            return Http::response($answer, 200);
        });
    }

    protected function magentoCalls(string $method, string $path): array
    {
        return array_values(array_filter(
            $this->magentoCalls,
            fn (array $c) => $c['method'] === strtoupper($method) && $c['path'] === $path,
        ));
    }

    protected function magentoStore(array $extra = []): MagentoStore
    {
        $store = MagentoStore::create(array_merge([
            'store_name' => 'Gear Depot',
            'base_url' => 'https://shop.magento.test',
            'store_code' => 'default',
            'website_id' => 1,
            'consumer_key' => 'ck-one',
            'enabled' => true,
        ], $extra));
        $store->consumer_secret = 'cs-one';
        $store->access_token = 'at-one';
        $store->access_token_secret = 'ats-one';
        $store->save();

        return $store->fresh();
    }
}
