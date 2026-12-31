<?php

declare(strict_types=1);

namespace App\Http;

use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;

class EventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('event') ? $this->user()->can('manage', $this->route('event')) : $this->user()->can('create', Event::class);
    }

    public function rules(): array
    {
        return ['name' => 'required|string|max:150', 'venue' => 'required|string|max:255', 'description' => 'required|string|max:8000', 'timezone' => 'required|timezone', 'opens_at' => 'required|date_format:Y-m-d H:i:s', 'closes_at' => 'required|date_format:Y-m-d H:i:s|after:opens_at|before_or_equal:starts_at', 'starts_at' => 'required|date_format:Y-m-d H:i:s|after:now', 'ends_at' => 'required|date_format:Y-m-d H:i:s|after:starts_at', 'cancel_at' => 'required|date_format:Y-m-d H:i:s|before_or_equal:starts_at', 'capacity' => 'required|integer|min:0|max:100000', 'price' => ['required', 'integer', 'between:0,100000000', function ($key, $value, $fail) {
            if ($value > 0 && $value < 100) {
                $fail('Minimum paid price is 100 paise.');
            }
        }], 'published' => 'required|boolean'];
    }
}
