<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePermission;
use App\Models\Setting;
use App\Providers\MailConfigServiceProvider;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class SettingController extends Controller
{
    public function edit(Request $request)
    {
        $setting = Setting::singleton();
        $activeTab = $request->route('tab', 'general');

        return view('settings.edit', compact('setting', 'activeTab'));
    }

    public function redirectLegacyEdit(Request $request)
    {
        return match ($request->query('tab', $request->route('tab'))) {
            'website' => redirect()->route('settings.website', [], 301),
            'mail' => redirect()->route('settings.mail', [], 301),
            'maintenance', 'scheduled_tasks' => redirect()->route('settings.scheduled_tasks', [], 301),
            default => redirect()->route('settings.general', [], 301),
        };
    }

    public function update(Request $request)
    {
        $setting = Setting::singleton();
        $original = $setting->getAttributes();

        if ($this->changesOnlyLockedPages($request)) {
            return back()->with('error', EnsurePermission::MESSAGE);
        }

        $input = $this->allowedInput($request, $setting);

        $data = Validator::make($input, [
            'company_name'                => ['nullable', 'string', 'max:255'],
            'company_email'               => ['nullable', 'email', 'max:255'],
            'telephone'                   => ['nullable', 'string', 'max:32'],
            'address_line1'               => ['nullable', 'string', 'max:255'],
            'address_line2'               => ['nullable', 'string', 'max:255'],
            'city'                        => ['nullable', 'string', 'max:128'],
            'state'                       => ['nullable', 'string', 'max:128'],
            'postal_code'                 => ['nullable', 'string', 'max:20'],
            'country'                     => ['nullable', 'string', 'max:128'],
            'from_email'                  => ['required', 'email', 'max:255'],
            'timezone'                    => ['required', 'string', 'timezone'],
            'activity_log_retention_days' => ['required', 'integer', 'min:' . min(7, $this->activityCap()), 'max:' . $this->activityCap()],
            'logo'                        => ['nullable', 'image', 'max:2048'],
            'favicon'                     => ['nullable', 'file', 'mimes:png,ico', 'max:512'],
            'mail_mailer'         => ['required', 'in:smtp,sendmail'],
            'mail_host'           => ['nullable', 'string', 'max:190'],
            'mail_port'           => ['nullable', 'integer', 'between:1,65535'],
            'mail_username'       => ['nullable', 'string', 'max:190'],
            'mail_password'       => ['nullable', 'string', 'max:190'],
            'mail_encryption'     => ['nullable', 'in:tls,ssl'],
            'mail_from_address'   => ['nullable', 'email', 'max:190'],
            'mail_from_name'      => ['nullable', 'string', 'max:190'],
            'clear_mail_password' => ['nullable', 'boolean'],
            'remove'              => ['nullable', 'in:logo,favicon'],
            'image_thumb_size'    => ['nullable', 'integer', 'between:' . implode(',', \App\Services\Media\ImageCache::LIMITS['thumb'])],
            'image_preview_size'  => ['nullable', 'integer', 'between:' . implode(',', \App\Services\Media\ImageCache::LIMITS['preview'])],
            'image_push_size'     => ['nullable', 'integer', 'between:' . implode(',', \App\Services\Media\ImageCache::LIMITS['push'])],
            'logo_nav_h'          => ['nullable', 'integer', 'between:' . implode(',', \App\Services\Media\LogoImage::LIMITS[\App\Services\Media\LogoImage::NAV])],
            'logo_login_h'        => ['nullable', 'integer', 'between:' . implode(',', \App\Services\Media\LogoImage::LIMITS[\App\Services\Media\LogoImage::LOGIN])],
        ], [], [
            'logo_nav_h'   => 'sidebar logo height',
            'logo_login_h' => 'sign-in logo height',
        ])->validate();
        foreach ([
            'image_thumb_size', 'image_preview_size', 'image_push_size',
            'logo_nav_h', 'logo_login_h',
        ] as $size) {
            if (! isset($data[$size])) {
                unset($data[$size]);
            }
        }

        $remove = (string) ($input['remove'] ?? '');
        foreach (['logo' => 'logo_path', 'favicon' => 'favicon_path'] as $what => $column) {
            if ($remove === $what && $setting->{$column}) {
                Storage::disk('public')->delete($setting->{$column});
                $data[$column] = null;
            }
        }

        if (($input['logo'] ?? null) instanceof UploadedFile) {
            if ($setting->logo_path) {
                Storage::disk('public')->delete($setting->logo_path);
            }
            $data['logo_path'] = $input['logo']->store('company', 'public');
        }

        if (($input['favicon'] ?? null) instanceof UploadedFile) {
            if ($setting->favicon_path) {
                Storage::disk('public')->delete($setting->favicon_path);
            }
            $data['favicon_path'] = $input['favicon']->store('company', 'public');
        }
        unset($data['favicon'], $data['logo']);

        if (filter_var($input['clear_mail_password'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $data['mail_password'] = null;
        } elseif (empty($data['mail_password'])) {
            unset($data['mail_password']);
        }
        unset($data['clear_mail_password']);

        unset($data['remove']);
        $setting->update($data);

        MailConfigServiceProvider::flushCache();
        \App\Services\Media\ImageCache::forget();
        \App\Services\Media\LogoImage::forget();

        $changes = ActivityLogger::diff($original, $setting->getAttributes(), [
            'company_name', 'company_email', 'telephone', 'address_line1', 'address_line2', 'city', 'state', 'postal_code', 'country',
            'from_email', 'timezone', 'activity_log_retention_days', 'image_thumb_size', 'image_preview_size', 'image_push_size',
            'mail_mailer', 'mail_host', 'mail_port', 'mail_username', 'mail_encryption', 'mail_from_address', 'mail_from_name',
        ]);
        ActivityLogger::log('updated', 'Setting', $setting->id, 'Website Settings', $changes);

        return back()->with('success', match ($remove) {
            'logo' => 'Logo removed.',
            'favicon' => 'Favicon removed.',
            default => 'Settings updated.',
        });
    }

    private const FLAGS = ['logo', 'favicon', 'remove', 'clear_mail_password', 'mail_password'];

    private const CARRIED = ['company_name', 'timezone', 'activity_log_retention_days', 'mail_mailer', 'from_email'];

    private function changesOnlyLockedPages(Request $request): bool
    {
        $user = $request->user();
        $touched = [];

        foreach (config('permission_pages.settings_fields', []) as $page => $fields) {
            foreach (array_diff($fields, self::CARRIED) as $field) {
                if ($request->request->has($field) || $request->hasFile($field)) {
                    $touched[$page] = $user->hasPermission('manage_' . $page);
                    break;
                }
            }
        }

        return $touched !== [] && ! in_array(true, $touched, true);
    }

    private function allowedInput(Request $request, Setting $setting): array
    {
        $user = $request->user();
        $fallback = ['timezone' => 'Asia/Manila', 'activity_log_retention_days' => 90, 'mail_mailer' => 'smtp'];
        $input = [];

        foreach (config('permission_pages.settings_fields', []) as $page => $fields) {
            $writable = $user->hasPermission('manage_' . $page);

            foreach ($fields as $field) {
                if (in_array($field, self::FLAGS, true)) {
                    if (! $writable) {
                        continue;
                    }

                    $value = in_array($field, ['logo', 'favicon'], true)
                        ? $request->file($field)
                        : $request->request->get($field);

                    if ($value !== null) {
                        $input[$field] = $value;
                    }

                    continue;
                }

                if (in_array($field, ['logo_nav_h', 'logo_login_h'], true) && ! ($writable && $request->request->has($field))) {
                    continue;
                }

                $input[$field] = $writable && $request->request->has($field)
                    ? $request->request->get($field)
                    : ($setting->getAttribute($field) ?? ($fallback[$field] ?? null));
            }
        }

        return $input;
    }

    public function sendTestMail(Request $request)
    {
        $data = $request->validate([
            'to' => ['required', 'email', 'max:190'],
        ]);

        try {
            Mail::raw(
                "This is a test message from VentaSync.\n\nIf you received this, your mail settings are working correctly.",
                function ($message) use ($data) {
                    $message->to($data['to'])->subject('VentaSync test email');
                }
            );

            ActivityLogger::log('tested', 'Setting', null, 'Mail Settings', ['to' => $data['to']]);

            return response()->json([
                'ok'      => true,
                'message' => 'Test email sent to ' . $data['to'] . '.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok'      => false,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function activityCap(): int
    {
        $cap = \App\Plans\Plan::limit('activity_days');

        return $cap === null ? 3650 : max(1, $cap);
    }
}
