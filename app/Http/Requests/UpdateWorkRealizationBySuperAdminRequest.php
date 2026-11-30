<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Models\WorkRealization;
use App\Services\CurrentClientService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWorkRealizationBySuperAdminRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $realization = $this->route('realization');

        if ($realization instanceof WorkRealization && $realization->product_id !== null) {
            $productId = $this->input('product_id');
            $productExistsForClient = filled($productId)
                && Product::query()->where('client_id', app(CurrentClientService::class)->id())->whereKey($productId)->exists();

            if (! $productExistsForClient) {
                $this->merge(['product_id' => $realization->product_id]);
            }
        }
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        $client = app(CurrentClientService::class);

        return $user?->status === 'active'
            && $client->isResolved()
            && $this->route('realization') instanceof WorkRealization
            && ($user->is_super_admin || $user->roleCodeFor($client->get()) === 'admin');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $clientId = app(CurrentClientService::class)->id();
        $realization = $this->route('realization');

        return [
            'work_date' => ['nullable', 'date'],
            'shift_id' => ['nullable', Rule::exists('shifts', 'id')->where(fn ($query) => $query
                ->when(! $this->user()?->is_super_admin, fn ($query) => $query->where(fn ($query) => $query
                    ->where('client_id', $clientId)
                    ->orWhere('id', $realization?->shift_id))))],
            'batch_no' => [
                'nullable',
                'string',
                Rule::unique('batches', 'batch_no')->where(fn ($query) => $query->where('client_id', $clientId))->ignore($realization?->batch_id),
            ],
            'product_id' => ['nullable', Rule::exists('products', 'id')->where(fn ($query) => $query->where('client_id', $clientId))],
            'cost_center_id' => ['nullable', 'integer', Rule::exists('cost_centers', 'id')->where(fn ($query) => $query
                ->where('client_id', $clientId)
                ->where(fn ($query) => $query
                    ->where('status', 'active')
                    ->orWhere('id', $realization?->cost_center_id)))],
            'total_output' => ['nullable', 'numeric', 'min:0'],
            'start_time' => ['nullable', 'date_format:H:i,H:i:s'],
            'end_time' => ['nullable', 'date_format:H:i,H:i:s'],
            'report' => ['nullable', 'string'],
            'result_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'employee_ids' => ['nullable', 'array'],
            'employee_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('employees', 'id')->where(fn ($query) => $query
                    ->where('status', 'active')
                    ->whereNotNull('user_id')
                    ->when(! $this->user()?->is_super_admin, fn ($query) => $query->where(fn ($query) => $query
                        ->where('client_id', $clientId)
                        ->orWhereIn('id', $realization?->employeeAssignments()->pluck('employee_id')->all() ?? [])))),
            ],
        ];
    }

    /**
     * Get the validation messages for the request.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cost_center_id.exists' => 'Cost center yang dipilih tidak aktif atau bukan milik client ini.',
        ];
    }
}
