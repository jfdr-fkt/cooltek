{{-- Marks the page as "JavaScript on" before it is drawn, so the booking wizard does not flash all steps. Allowed by the CSP through the per-request nonce. --}}
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">document.documentElement.classList.add('js');</script>
