<?php

namespace App\Http\Requests;

use App\Models\Patient;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('patients.manage') && $this->user()->facilityLimit() !== 0;
    }

    protected function prepareForValidation(): void
    {
        $digits = array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range('0', '9'));
        foreach (['national_id', 'phone', 'mrn'] as $key) {
            is_string($this->input($key)) && $this->merge([$key => strtr($this->input($key), $digits)]);
        }
        foreach (['name_ar', 'name_en'] as $key) {
            is_string($this->input($key)) && $this->merge([$key => preg_replace('/\s+/u', ' ', $this->input($key))]);
        }
    }

    public function rules(): array
    {
        $patient = $this->patient();
        $new = ! $patient->exists;
        // A value that is already missing may stay missing until the source document is checked; it cannot be cleared.
        $keep = fn (string $field) => $new || $patient->$field !== null ? 'required' : 'nullable';
        $list = fn (string $name) => Rule::in(config("fieldcare.$name"));

        return [
            'name_ar' => ['nullable', 'required_without:name_en', 'string', 'max:150', 'regex:/^[\p{Arabic}\s\'\-]+$/u'],
            'name_en' => ['nullable', 'required_without:name_ar', 'string', 'max:150', 'regex:/^[\p{Latin}\s\'.\-]+$/u'],
            'national_id' => ['nullable', 'digits:9'],
            'date_of_birth' => ['nullable', $patient->date_of_birth ? 'required' : 'required_without:reported_age', 'date_format:Y-m-d'],
            'reported_age' => ['nullable', 'integer', 'between:0,120'],
            'gender' => [$keep('gender'), $list('genders')],
            'nationality' => ['nullable', $list('nationalities')],
            'marital_status' => ['nullable', $list('marital_statuses')],
            'governorate' => [$keep('governorate'), $list('governorates')],
            'city' => ['nullable', 'string', 'max:100'],
            'area' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'regex:/^\+?[0-9][0-9\s\-]{6,18}$/'],
            'household_size' => ['nullable', 'integer', 'between:1,60'],
            'children_count' => ['nullable', 'integer', 'between:0,59'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'registration_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]
        + ($this->user()->facilityLimit() === null ? ['facility_id' => ['required', Rule::exists('facilities', 'id')->where('is_active', true)]] : [])
        + ($new ? [] : ['status' => ['required', $list('patient_statuses')]])
        + (! $new && ! $patient->mrn ? ['mrn' => ['nullable', 'regex:/^MRN-\d{6}$/', Rule::unique('patients', 'mrn')]] : []);
    }

    public function messages(): array
    {
        return ['name_ar.regex' => __('ui.name_ar_letters'), 'name_en.regex' => __('ui.name_en_letters'), 'mrn.regex' => __('ui.mrn_format')];
    }

    /** Checks between fields. An old inconsistency does not block an unrelated correction. */
    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $born = $this->input('date_of_birth') ? CarbonImmutable::parse($this->input('date_of_birth')) : null;
            $registered = CarbonImmutable::parse($this->input('registration_date'));
            if ($born && $this->changed('date_of_birth', 'registration_date') && ($born->gt($registered) || $born->lt($registered->subYears(120)))) {
                $v->errors()->add('date_of_birth', __('ui.dob_range'));
            } elseif ($born && $this->filled('reported_age') && $this->changed('date_of_birth', 'reported_age', 'registration_date')
                && abs((int) $born->diffInYears($registered) - $this->integer('reported_age')) > 1) {
                $v->errors()->add('reported_age', __('ui.age_mismatch'));
            }
            if ($this->filled('children_count') && $this->filled('household_size') && $this->changed('children_count', 'household_size')
                && $this->integer('children_count') >= $this->integer('household_size')) {
                $v->errors()->add('children_count', __('ui.children_household'));
            }
        }];
    }

    private function patient(): Patient
    {
        return $this->route('patient') ?? new Patient;
    }

    private function changed(string ...$fields): bool
    {
        foreach ($fields as $field) {
            if (substr((string) $this->patient()->getRawOriginal($field), 0, 10) !== (string) $this->input($field)) {
                return true;
            }
        }

        return false;
    }
}
