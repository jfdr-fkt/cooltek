@extends('layouts.public')

@section('title', 'Privacy Policy')

@section('content')
    <article class="prose-legal" lang="en">
        <h1 class="text-2xl font-semibold">Privacy Policy</h1>
        <p class="text-sm text-slate-600">Last updated: {{ \Carbon\Carbon::parse(config('cooltek.privacy.policy_updated'))->format('F j, Y') }}</p>
        @include('partials.legal-language')

        <p>
            This policy explains how {{ config('cooltek.business.name') }} ("the shop", "we") collects and uses personal data
            through the Cooltek booking website and when you book by call or Messenger, in line with the Data Privacy Act of
            2012 (Republic Act No. 10173) and its Implementing Rules and Regulations.
        </p>

        <h2>1. Who is responsible for your data</h2>
        <p>
            The personal information controller is {{ config('cooltek.business.name') }},
            {{ config('cooltek.business.address') }}.
            @if (config('cooltek.business.phone'))
                For privacy questions or requests, call {{ config('cooltek.business.phone') }}
            @endif
            @if (config('cooltek.business.email'))
                or email {{ config('cooltek.business.email') }}
            @endif
            or use the <a class="link" href="{{ route('data-requests.create') }}">data rights form</a>.
        </p>

        <h2>2. What we collect</h2>
        <p>We only collect what is needed to schedule and do the job:</p>
        <ul>
            <li><strong>Booking details:</strong> your name, mobile number, the address where the job will be done, your town or area, the service you need, the day you prefer, the number of units, and an optional description of the problem. If you book by call or Messenger, the shop enters these details for you.</li>
            <li><strong>Map pin (optional):</strong> if you pin your house on the map, its exact location, so the technician can find it. We only save the pin you set; we never track where your phone is.</li>
            <li><strong>Unit details</strong> recorded by the technician: brand, model, and, if you give it, the Citi Hardware receipt number and the purchase and installation dates (used to show warranty status).</li>
            <li><strong>Job records:</strong> what the technician found and did, the price assessed on site, and how you paid (cash or GCash, the amount, and the GCash reference number if any).</li>
            <li><strong>Earlier records:</strong> the shop may copy its earlier customers and jobs from its paper logbook: name, mobile number, address, area, the unit's brand and model, its purchase and installation details, and the last service. This keeps a returning customer's history and warranty.</li>
            <li><strong>Technical data:</strong> your IP address is used to stop abuse of the forms (rate limiting). When you visit, your IP address and browser type are also stored with your session, which is deleted after it expires. When you send a booking request, cancel a booking or send a privacy request, your IP address is saved in the shop's activity log and deleted from it after {{ config('cooltek.privacy.ip_retention_days') }} days. We do not use analytics, advertising or tracking tools.</li>
        </ul>
        <p>We do not ask for birthdays, government IDs, card numbers or passwords from customers.</p>

        <h2>3. Why we use it</h2>
        <ul>
            <li>To receive, schedule and confirm your booking, and to contact you about it by call or Messenger.</li>
            <li>To send a technician, record the work done and the payment, and keep the 3-month shop warranty record.</li>
            <li>To show the warranty status of your unit and, if you are a returning customer, to remind you when a yearly cleaning is due.</li>
            <li>To keep the website secure.</li>
        </ul>
        <p>
            We process your data based on your consent, which you give when you send a booking request, and because it is
            needed to provide the service you asked for. You can withdraw your consent at any time; we will then stop
            using your data except where we must keep records (see section 6).
        </p>

        <h2>4. Who can see it</h2>
        <ul>
            <li>The shop's administrator can see all booking records.</li>
            <li>A technician can see only the jobs assigned to them, including your name, number and address, so they can reach you.</li>
            <li>The company hosting the website stores the data on its servers on our behalf.</li>
            <li>If the assigned technician taps "Directions" to find your place, your map pin (or, without one, your service address) is sent to Google Maps from the technician's phone.</li>
            <li>The booking map shows pictures from OpenStreetMap. Your browser fetches them directly, so OpenStreetMap sees your IP address and the area you look at, but not your name, number or pin.</li>
            <li>Job alarms and new-request notices for the shop's staff go through Google Firebase Cloud Messaging (the staff app) or the push service of the staff member's browser. They carry the day or time of the job, the service, the town and at most your initials, never your number or address.</li>
            <li>If the technician puts a QR sticker on your aircon, anyone who scans it sees that aircon's brand and model, its past services and its warranty, but never your name, number or address. A booking made from the sticker is filed under that aircon only if it uses the mobile number on record. Ask the shop to turn a sticker off at any time.</li>
            <li>Photos and videos of the shop's work on this website do not show customers' names, numbers or addresses. If you see your home or yourself in one and want it taken down, contact the shop and we will remove it.</li>
        </ul>
        <p>We do not sell, rent or share your personal data with advertisers or other businesses.</p>

        <h2>5. How we protect it</h2>
        <ul>
            <li>The website uses an encrypted connection (HTTPS).</li>
            <li>Mobile numbers, addresses, map pins and GCash reference numbers are encrypted in the database.</li>
            <li>Staff log in with their own accounts. Passwords are stored only as secure hashes, and repeated wrong logins are blocked.</li>
            <li>Every staff action on booking records is saved in an activity log.</li>
            <li>The booking status page needs both your reference code and your mobile number, and shows no personal details beyond your booking.</li>
        </ul>

        <h2>6. How long we keep it</h2>
        <p>
            We keep booking, job and warranty records for as long as your unit is covered by a warranty and for up to
            {{ config('cooltek.privacy.retention_years') }} years after your last service, for warranty claims and the shop's records.
            After that, or earlier if you ask and the law allows it, we delete your name and contact details. Job and payment
            totals may be kept without anything that identifies you. IP addresses in the activity log are deleted after
            {{ config('cooltek.privacy.ip_retention_days') }} days.
        </p>

        <h2>7. Your rights</h2>
        <p>Under the Data Privacy Act you have the right to:</p>
        <ul>
            <li>be informed about how your data is used (this policy);</li>
            <li>get a copy of your personal data;</li>
            <li>have wrong or incomplete data corrected;</li>
            <li>object to or withdraw consent for processing;</li>
            <li>have your data deleted or blocked;</li>
            <li>receive your data in a commonly used format;</li>
            <li>be compensated for damages caused by inaccurate or unlawfully used data; and</li>
            <li>file a complaint with the National Privacy Commission (privacy.gov.ph).</li>
        </ul>
        <p>
            To use these rights, fill in the <a class="link" href="{{ route('data-requests.create') }}">data rights form</a>
            or call the shop. We will confirm your identity by calling the number on record before acting, and we aim to respond
            within {{ config('cooltek.privacy.response_days') }} days.
        </p>

        <h2>8. Children</h2>
        <p>
            Bookings must be made by a person who is at least {{ config('cooltek.privacy.minimum_age') }} years old.
            We do not knowingly collect data from children. If you believe a child has sent us their details, contact the shop
            and we will delete them.
        </p>

        <h2>9. Cookies</h2>
        <p>We only use cookies that the website needs to work securely. See the <a class="link" href="{{ route('legal.cookies') }}">Cookie Policy</a>.</p>

        <h2>10. Changes to this policy</h2>
        <p>If we change this policy, we will update the date at the top of this page. Important changes will also be shown on the booking page.</p>
    </article>
@endsection
