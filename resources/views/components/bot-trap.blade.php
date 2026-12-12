{{-- Bot protection fields (see App\Http\Middleware\ProtectFromBots). People never see or fill these. --}}
<div class="honeypot" aria-hidden="true">
    <label for="website">{{ __('Leave this field empty') }}</label>
    <input type="text" id="website" name="website" value="" tabindex="-1" autocomplete="off">
</div>
<input type="hidden" name="_started" value="{{ \App\Http\Middleware\ProtectFromBots::token() }}">
