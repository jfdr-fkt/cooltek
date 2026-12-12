{{-- Translations of the messages app.js writes (App\Support\ScriptText). Data only: never run as a script. --}}
@php($scriptText = \App\Support\ScriptText::translations())
@if ($scriptText !== [])
    <script type="application/json" id="cooltek-text" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">@json($scriptText)</script>
@endif
