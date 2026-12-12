@extends('layouts.public')

@section('title', 'Terms of Service')

@section('content')
    <article class="prose-legal" lang="en">
        <h1 class="text-2xl font-semibold">Terms of Service</h1>
        <p class="text-sm text-slate-600">Last updated: {{ \Carbon\Carbon::parse(config('cooltek.privacy.policy_updated'))->format('F j, Y') }}</p>
        @include('partials.legal-language')

        <p>
            These terms apply when you use the Cooltek website to request a service from {{ config('cooltek.business.name') }}
            ("the shop"), {{ config('cooltek.business.address') }}. By sending a booking request you agree to them.
        </p>

        <h2>1. Who can book</h2>
        <p>You must be at least {{ config('cooltek.privacy.minimum_age') }} years old and give true, complete details. No account is needed.</p>

        <h2>2. Services and coverage</h2>
        <ul>
            <li>The shop installs aircon units (residential and commercial, not industrial) and services them (cleaning, repair and troubleshooting).</li>
            <li>Cleaning and repair are offered in: {{ $servicingTowns->join(', ', ' and ') ?: 'the towns listed on the booking page' }}.</li>
            <li>Installation requests from other locations are accepted for the shop's review.</li>
        </ul>

        <h2>3. A request is not yet a booking</h2>
        <p>
            Sending the form creates a <strong>request</strong> with a reference code. It becomes a booking only when the shop
            confirms the date and time, by call or Messenger. The days on the booking page, and the Full mark on some of them,
            are a guide only, because the time a job takes depends on the unit, the problem and the site. If the day you pick is
            full, your request goes on a waiting list in the order received, and the shop will offer you the next open date.
            The shop may decline a request, for example if it is outside the coverage area.
        </p>

        <h2>4. Prices and payment</h2>
        <ul>
            <li>No price is shown or charged online. The technician checks the unit and tells you the price on site before doing the work.</li>
            <li>You may decline the price on site. There is no fee for backing out.</li>
            <li>Payment is made to the technician after the work, by cash or GCash. The technician records the amount and, for GCash, the reference number.</li>
        </ul>

        <h2>5. Cancelling or changing a booking</h2>
        <p>
            You can cancel free of charge at any time before the technician starts, on the
            <a class="link" href="{{ route('track.create') }}">Track my booking</a> page or by calling the shop.
            If the shop needs to move your booking, it will tell you the new time by call or Messenger.
            See <a class="link" href="{{ route('legal.refunds') }}">Refunds and Cancellations</a>.
        </p>

        <h2>6. Warranty</h2>
        <ul>
            <li>
                <strong>Shop warranty:</strong> {{ config('cooltek.warranty.shop_months') }} months from the day an installation
                or service job is completed. It covers leaking, and accidental breaking of the unit or its parts by the technician
                during the job. Replacing a broken unit or part can take weeks.
            </li>
            <li>
                <strong>Citi Hardware warranty:</strong> units bought at Citi Hardware and installed by Citi Hardware or an authorized
                technician carry the store's warranty ({{ config('cooltek.warranty.citi_parts_years') }} year on parts and
                {{ config('cooltek.warranty.citi_compressor_years') }} years on the compressor). It becomes void if the unit is installed
                by someone else, and it does not cover servicing. This warranty is given by Citi Hardware, not by the shop.
                The website shows it for your information only.
            </li>
        </ul>

        <h2>7. Your responsibilities</h2>
        <ul>
            <li>Give a correct address and a mobile number where you can be reached.</li>
            <li>Make sure someone of legal age is present and the unit can be safely reached at the scheduled time.</li>
            <li>Do not use the website to send false requests or to disrupt it. Requests that look automated or abusive may be blocked.</li>
        </ul>

        <h2>8. Website availability</h2>
        <p>
            We try to keep the website working, but it may sometimes be unavailable. If you cannot book online, call or
            message the shop. Nothing in these terms limits your rights under the Consumer Act of the Philippines
            (Republic Act No. 7394).
        </p>

        <h2>9. Privacy</h2>
        <p>How we use your data is explained in the <a class="link" href="{{ route('legal.privacy') }}">Privacy Policy</a>.</p>

        <h2>10. Contact</h2>
        <p>
            {{ config('cooltek.business.name') }}, {{ config('cooltek.business.address') }}.
            @if (config('cooltek.business.phone'))
                Phone: {{ config('cooltek.business.phone') }}.
            @endif
        </p>
    </article>
@endsection
