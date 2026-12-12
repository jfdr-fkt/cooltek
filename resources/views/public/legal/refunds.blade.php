@extends('layouts.public')

@section('title', 'Refunds and Cancellations')

@section('content')
    <article class="prose-legal" lang="en">
        <h1 class="text-2xl font-semibold">Refunds and Cancellations</h1>
        <p class="text-sm text-slate-600">Last updated: {{ \Carbon\Carbon::parse(config('cooltek.privacy.policy_updated'))->format('F j, Y') }}</p>
        @include('partials.legal-language')

        <h2>Nothing is paid online</h2>
        <p>
            The Cooltek website does not take payments. You pay the technician on site, by cash or GCash, only after you have
            agreed to the price and the work is done. Because nothing is collected when you book, there is nothing to refund
            if a booking is cancelled.
        </p>

        <h2>Cancelling</h2>
        <ul>
            <li>You can cancel free of charge at any time before the technician starts the job.</li>
            <li>Cancel on the <a class="link" href="{{ route('track.create') }}">Track my booking</a> page (you need your reference code and mobile number), or call the shop.</li>
            <li>If you decline the price the technician gives on site, there is no fee.</li>
            <li>When you cancel, your place on the schedule is offered to the next customer on the waiting list.</li>
        </ul>

        <h2>If the shop cancels or moves your booking</h2>
        <p>The shop will tell you by call or Messenger and offer another date. No fee applies.</p>

        <h2>Problems after the job</h2>
        <p>
            Leaking, or accidental breaking of the unit or its parts by the technician during the job, is covered by the
            {{ config('cooltek.warranty.shop_months') }}-month shop warranty. The shop will return to fix the problem.
            Replacing a broken unit or part can take weeks. Contact the shop with your reference code to report a problem.
        </p>
        <p>
            For any other concern about a payment you made, contact the shop. Each case is reviewed by the owner.
            Your rights under the Consumer Act of the Philippines (Republic Act No. 7394) are not affected.
        </p>
    </article>
@endsection
