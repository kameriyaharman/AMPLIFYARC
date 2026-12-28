{{-- Name, phone, email and, when switched on, SMS verification. The company_site box catches bots. --}}
@props(['otp' => false, 'names' => ['name', 'phone', 'email']])
<div class="space-y-4" x-data="otp({{ $otp ? 'true' : 'false' }})">
    <x-field :name="$names[0]" label="Your name" required maxlength="80" autocomplete="name" data-check="name" /><div><x-field :name="$names[1]" label="Mobile number" type="tel" required autocomplete="tel-national" maxlength="18" pattern="[6-9][0-9]{9}" title="10-digit mobile number" placeholder="10-digit number" data-check="mobile" x-ref="phone" />
        @if ($otp)<button type="button" class="link mt-1.5 text-sm" @click="request($refs.phone.value)" :disabled="busy" x-text="sent ? 'Send the code again' : 'Send verification code'">Send verification code</button><p class="text-sm text-slate-600" x-text="note" role="status"></p>@endif</div>
    @if ($otp)<x-field name="otp" label="6-digit code" inputmode="numeric" pattern="\d{6}" autocomplete="one-time-code" />@endif
    <x-field :name="$names[2]" label="Email" type="email" maxlength="190" autocomplete="email" data-check="email" />
    <div class="absolute -left-[9999px]" aria-hidden="true"><label>Company site<input name="company_site" tabindex="-1" autocomplete="off"></label></div>
</div>
