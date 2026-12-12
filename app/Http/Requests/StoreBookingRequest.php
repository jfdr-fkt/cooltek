<?php

namespace App\Http\Requests;

use App\Models\ServiceArea;
use App\Models\ServiceType;
use App\Support\BookingWindow;
use App\Support\MapPin;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Public booking request (screen S1). Only the data needed to do the job is
 * collected: the services with their number of units, town and barangay, day, name,
 * mobile number, address, an optional description of the problem and, if they choose, a map pin
 * of the house so the technician finds it (data minimization, RA 10173).
 *
 * services[] holds the chosen service ids and units[id] the units of each one, so one
 * visit can be, for example, cleaning of the old units and installation of new ones.
 */
class StoreBookingRequest extends FormRequest
{
    public const NAME_PATTERN = "/^[\pL\pM][\pL\pM .,'\-ñÑ]*$/u";

    /** @var Collection<int, ServiceType>|null */
    private ?Collection $activeServices = null;

    private ServiceArea|false|null $area = false;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'contact_number' => PhoneNumber::normalize($this->input('contact_number')),
            'full_name' => preg_replace('/\s+/u', ' ', trim((string) $this->input('full_name'))),
        ]);
    }

    public function rules(): array
    {
        // Items are checked in memory against one list (no query per item), and only when the list is
        // no longer than the services offered: a longer, tampered list is refused by "max" alone.
        $serviceIds = $this->activeServices()->modelKeys();
        $maxServices = max(1, count($serviceIds));

        return [
            'services' => ['required', 'array', 'min:1', 'max:'.$maxServices],
            'services.*' => count((array) $this->input('services')) <= $maxServices ? ['bail', 'integer', 'distinct', Rule::in($serviceIds)] : [],
            ...$this->unitRules(),
            'area_id' => ['required', 'integer', Rule::exists('service_areas', 'area_id')->where('status', 'active')],
            // Towns with a barangay list need one of their own barangays; "Other location" has none.
            'barangay_id' => [
                Rule::requiredIf(fn (): bool => $this->chosenArea()?->barangays()->exists() ?? false),
                'nullable',
                'integer',
                Rule::exists('barangays', 'barangay_id')->where('area_id', $this->integer('area_id')),
            ],
            'preferred_date' => ['required', 'date_format:Y-m-d', ...$this->dateWindow()],
            'full_name' => ['required', 'string', 'min:2', 'max:100', 'regex:'.self::NAME_PATTERN],
            'contact_number' => ['required', 'string', 'regex:'.PhoneNumber::PATTERN],
            'service_address' => ['required', 'string', 'min:5', 'max:255'],
            'problem_description' => ['nullable', 'string', 'max:1000'],
            ...MapPin::rules(),
            'consent' => ['accepted'],
        ];
    }

    /** Customers pick from the first open day (tomorrow, or the day after once it is past 5 PM) up to two weeks ahead. */
    protected function dateWindow(): array
    {
        return [
            'after_or_equal:'.BookingWindow::firstDay()->format('Y-m-d'),
            'before_or_equal:'.BookingWindow::lastDay()->format('Y-m-d'),
        ];
    }

    /** Coverage rule: servicing only in covered towns; installation from any location. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['services', 'services.*', 'area_id'])) {
                    return;
                }

                $area = $this->chosenArea();
                $wantsServicing = $this->activeServices()
                    ->only($this->selectedServiceIds())
                    ->contains(fn (ServiceType $service): bool => ! $service->isInstallation());

                if ($area && ! $area->servicing_covered && $wantsServicing) {
                    $towns = ServiceArea::active()->where('servicing_covered', true)->orderBy('area_name')->pluck('area_name')->join(', ', ' '.__('and').' ');
                    $validator->errors()->add('area_id', __('Cleaning and repair are only offered in :towns. Installation is accepted from any location.', ['towns' => $towns]));
                }
            },
        ];
    }

    public function messages(): array
    {
        $firstDay = BookingWindow::firstDay();
        $lastDay = BookingWindow::lastDay();

        return [
            'services.required' => __('Pick at least one service.'),
            'services.min' => __('Pick at least one service.'),
            'barangay_id.required' => __('Pick your barangay.'),
            'barangay_id.exists' => __('Pick a barangay of the town you chose.'),
            'contact_number.regex' => __('Enter an 11-digit Philippine mobile number, for example 0917 123 4567.'),
            'full_name.regex' => __('Use letters only for your name.'),
            'preferred_date.after_or_equal' => BookingWindow::pastCutoff()
                ? __('Requests for tomorrow close at :time. Please pick a day from :day onward.', ['time' => BookingWindow::cutoffLabel(), 'day' => $firstDay->translatedFormat('D, M j')])
                : __('Please pick a day from tomorrow onward.'),
            'preferred_date.before_or_equal' => __('We take bookings up to :period ahead. Please pick a day until :day.', ['period' => BookingWindow::aheadLabel(), 'day' => $lastDay->translatedFormat('D, M j')]),
            'consent.accepted' => __('Please confirm that you are 18 or older and agree to the Terms and Privacy Policy.'),
            ...MapPin::messages(),
        ];
    }

    public function attributes(): array
    {
        $units = $this->activeServices()
            ->only($this->selectedServiceIds())
            ->mapWithKeys(fn (ServiceType $service): array => ['units.'.$service->service_type_id => __('number of units for :service', ['service' => mb_strtolower(__($service->type_name))])]);

        return [
            'services' => __('service'),
            'services.*' => __('service'),
            'area_id' => __('town or area'),
            'barangay_id' => __('barangay'),
            'preferred_date' => __('day'),
            'full_name' => __('name'),
            'contact_number' => __('mobile number'),
            'service_address' => __('address'),
            'problem_description' => __('problem description'),
            ...$units->all(),
        ];
    }

    /**
     * Only these fields reach the service layer. services is [service_type_id => units], in service order.
     *
     * @return array{services: array<int, int>, area_id: int, barangay_id: ?int, preferred_date: string, full_name: string, contact_number: string, service_address: string, location_pin: ?string, problem_description: ?string}
     */
    public function bookingData(): array
    {
        $services = collect($this->validated('services'))
            ->map(fn (mixed $id): int => (int) $id)
            ->sort()
            ->mapWithKeys(fn (int $id): array => [$id => (int) $this->validated('units.'.$id)])
            ->all();

        return [
            'services' => $services,
            'area_id' => (int) $this->validated('area_id'),
            'barangay_id' => $this->validated('barangay_id') === null ? null : (int) $this->validated('barangay_id'),
            'preferred_date' => $this->validated('preferred_date'),
            'full_name' => $this->validated('full_name'),
            'contact_number' => $this->validated('contact_number'),
            'service_address' => $this->validated('service_address'),
            'location_pin' => MapPin::fromInput($this->validated('pin_lat'), $this->validated('pin_lng'))?->toStored(),
            'problem_description' => $this->validated('problem_description'),
        ];
    }

    /** Units are asked for each chosen service only; the boxes of services left unticked are ignored. */
    private function unitRules(): array
    {
        $rules = ['units' => ['sometimes', 'array']];

        foreach ($this->selectedServiceIds() as $id) {
            $rules['units.'.$id] = ['required', 'integer', 'min:1', 'max:'.config('cooltek.booking.max_units')];
        }

        return $rules;
    }

    /** @return list<int> the chosen services that exist and are offered */
    private function selectedServiceIds(): array
    {
        $chosen = array_filter((array) $this->input('services', []), fn (mixed $id): bool => is_string($id) || is_int($id));

        return array_values(array_intersect($this->activeServices()->modelKeys(), array_map('intval', $chosen)));
    }

    /** @return Collection<int, ServiceType> */
    private function activeServices(): Collection
    {
        return $this->activeServices ??= ServiceType::active()->orderBy('service_type_id')->get()->keyBy('service_type_id');
    }

    private function chosenArea(): ?ServiceArea
    {
        if ($this->area === false) {
            $this->area = ServiceArea::active()->find($this->integer('area_id'));
        }

        return $this->area;
    }
}
