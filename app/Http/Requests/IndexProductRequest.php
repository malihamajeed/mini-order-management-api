<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * sort_by/sort_dir are whitelisted via Rule::in rather than accepted as
     * raw column names, so they can never become a SQL-injection vector and
     * an invalid value 422s instead of silently doing something unexpected.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            // Deliberately not the 'boolean' rule: that rule only accepts
            // true/false/1/0/"1"/"0" (strict), which would 422 on the very
            // natural `?in_stock=true` query string. Any string is allowed
            // here; the controller reads it with $request->boolean(), which
            // uses FILTER_VALIDATE_BOOLEAN and understands "true"/"false" too.
            'in_stock' => ['nullable', 'string'],
            'sort_by' => ['nullable', 'string', Rule::in(['name', 'price', 'stock', 'created_at'])],
            'sort_dir' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
