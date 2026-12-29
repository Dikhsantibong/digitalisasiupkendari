<?php

namespace App\Http\Requests\Admin;

use App\Services\Notifications\ReminderSettings;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ReminderSettingsRequest extends FormRequest
{
    /**
     * Authorisation is handled by the controller's permission check.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ReminderSettings::rules(array_map(strval(...), array_keys((array) $this->input('reminders'))));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ReminderSettings::messages();
    }
}
