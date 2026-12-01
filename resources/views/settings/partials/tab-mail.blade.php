@php
    $mailer = old('mail_mailer', $setting->mail_mailer ?? 'smtp');
    $hasStoredPassword = ! empty($setting->mail_password);
@endphp
<x-ui.settings-sheet title="Mail server" line="How VentaSync sends its mail.">
    <x-ui.select name="mail_mailer" id="st-mailer" label="Send through" :options="['smtp' => 'SMTP server', 'sendmail' => 'PHP Mail']" :value="$mailer" required
        data-smtp-toggle="st-smtp" :disabled="$ro"
        help="PHP Mail needs no account but is often filtered as spam. SMTP sends as that account." />
</x-ui.settings-sheet>

<div id="st-smtp" class="set-smtp" @if ($mailer !== 'smtp') hidden @endif>
    <x-ui.settings-sheet title="SMTP account" line="From your mail provider.">
        <x-ui.input name="mail_host" id="st-mail-host" label="Host" :value="$setting->mail_host" maxlength="190" mono placeholder="smtp.example.com" :readonly="$ro" />
        <x-ui.input name="mail_port" id="st-mail-port" type="number" label="Port" :value="$setting->mail_port" min="1" max="65535" mono placeholder="587" :readonly="$ro"
            help="Usually 587 for TLS, 465 for SSL." />
        <x-ui.select name="mail_encryption" id="st-mail-enc" label="Encryption" :options="['' => 'None', 'tls' => 'TLS', 'ssl' => 'SSL']" :value="$setting->mail_encryption ?? ''" :disabled="$ro" />
        <x-ui.input name="mail_username" id="st-mail-user" label="Username" :value="$setting->mail_username" maxlength="190" autocomplete="off" :readonly="$ro" />
        <x-ui.input name="mail_password" id="st-mail-pass" type="password" label="Password" value="" maxlength="190" autocomplete="new-password" :readonly="$ro"
            :help="$hasStoredPassword ? 'A password is saved. Leave this empty to keep it.' : 'None saved yet.'" />
        @if ($hasStoredPassword && ! $ro)
            <x-ui.switch name="clear_mail_password" id="st-mail-forget" label="Forget the saved password" />
        @endif
    </x-ui.settings-sheet>
</div>

<x-ui.settings-sheet title="Sender" line="From address and From name, when set, take the place of the sender address and the company name.">
    <x-ui.input name="from_email" id="st-from-email" type="email" label="Sender address" :value="$setting->from_email" required maxlength="255" :readonly="$ro" />
    <x-ui.input name="mail_from_address" id="st-mail-from" type="email" label="From address" :value="$setting->mail_from_address" maxlength="190" placeholder="no-reply@example.com" :readonly="$ro" />
    <x-ui.input name="mail_from_name" id="st-mail-from-name" label="From name" :value="$setting->mail_from_name" maxlength="190" :placeholder="$setting->company_name ?: config('app.name')" :readonly="$ro" />
</x-ui.settings-sheet>
