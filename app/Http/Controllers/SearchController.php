<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Catalog\Order;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

class SearchController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        if (strlen($q) < 2) {
            return response()->json(['results' => []]);
        }

        $user = $request->user();
        $results = [];

        if ($user->hasPermission('view_sales/order')) {
            $this->orders($q, $results);
        }

        if ($user->hasPermission('view_catalog/product')) {
            $this->products($q, $results);
        }

        if ($user->hasPermission('view_settings/user')) {
            $this->users($q, $results);
        }

        if (Route::has('ext.audit.activity-log.index') && $user->hasPermission('view_audit/activity_log')) {
            $this->activity($q, $results);
        }

        return response()->json(['results' => $results]);
    }

    private function orders(string $q, array &$results): void
    {
        $orders = Order::query()
            ->where(function ($sub) use ($q) {
                $sub->where('firstname', 'like', '%' . $q . '%')
                    ->orWhere('lastname', 'like', '%' . $q . '%')
                    ->orWhere('email', 'like', '%' . $q . '%')
                    ->orWhere('channel_order_id', 'like', '%' . $q . '%');
                if ((int) $q > 0) {
                    $sub->orWhere('order_id', '=', (int) $q);
                }
            })
            ->orderByDesc('order_id')
            ->limit(5)
            ->get(['order_id', 'firstname', 'lastname', 'email', 'channel_order_id', 'total']);

        foreach ($orders as $o) {
            $results[] = [
                'category' => 'Orders',
                'label' => '#' . $o->order_id . ' · ' . $o->firstname . ' ' . $o->lastname,
                'sub' => $o->channel_order_id ?: $o->email,
                'url' => route('orders.show', $o->order_id),
            ];
        }
    }

    private function products(string $q, array &$results): void
    {
        $langId = (int) config('catalog.default_language_id');
        $products = DB::table('products as p')
            ->join('product_descriptions as pd', function ($j) use ($langId) {
                $j->on('p.product_id', '=', 'pd.product_id')
                    ->where('pd.language_id', '=', $langId);
            })
            ->where(function ($sub) use ($q) {
                $sub->where('pd.name', 'like', '%' . $q . '%')
                    ->orWhere('p.sku', 'like', '%' . $q . '%');
            })
            ->orderByDesc('p.product_id')
            ->limit(5)
            ->get(['p.product_id', 'pd.name', 'p.sku']);

        foreach ($products as $p) {
            $results[] = [
                'category' => 'Products',
                'label' => $p->name,
                'sub' => $p->sku ?: 'ID: ' . $p->product_id,
                'url' => route('products.edit', $p->product_id),
            ];
        }
    }

    private function users(string $q, array &$results): void
    {
        $users = User::query()
            ->where(function ($sub) use ($q) {
                $sub->where('name', 'like', '%' . $q . '%')
                    ->orWhere('username', 'like', '%' . $q . '%')
                    ->orWhere('email', 'like', '%' . $q . '%');
            })
            ->orderBy('name')
            ->limit(5)
            ->get(['id', 'name', 'email']);

        foreach ($users as $u) {
            $results[] = [
                'category' => 'Users',
                'label' => $u->name,
                'sub' => $u->email,
                'url' => route('users.edit', $u->id),
            ];
        }
    }

    private function activity(string $q, array &$results): void
    {
        $logs = ActivityLog::query()
            ->where('subject_label', 'like', '%' . $q . '%')
            ->orderByDesc('created_at')
            ->limit(5)
            ->get(['id', 'action', 'subject_type', 'subject_label', 'created_at']);

        foreach ($logs as $log) {
            $results[] = [
                'category' => 'Activity',
                'label' => ucfirst($log->action) . ' ' . ($log->subject_type ?? ''),
                'sub' => $log->subject_label,
                'url' => route('ext.audit.activity-log.index', ['q' => $q]),
            ];
        }
    }
}
