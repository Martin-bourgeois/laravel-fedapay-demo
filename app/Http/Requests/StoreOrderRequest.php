<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'description' => ['nullable', 'string', 'max:255'],
            // XOF n'a pas de centimes : montant entier, minimum 100 F CFA
            'amount' => ['required', 'integer', 'min:100', 'max:5000000'],
            'customer_firstname' => ['required', 'string', 'max:80'],
            'customer_lastname' => ['required', 'string', 'max:80'],
            'customer_email' => ['required', 'email', 'max:160'],
            // Numéro béninois sans indicatif, ex. 0197000000
            'customer_phone' => ['nullable', 'regex:/^\d{8,10}$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'customer_phone.regex' => 'Le numéro doit contenir 8 à 10 chiffres, sans indicatif.',
        ];
    }
}
