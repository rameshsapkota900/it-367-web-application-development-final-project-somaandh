<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Validate the query string of a list endpoint before it reaches the database.
     * Bad input (e.g. ?booking_date=abc, ?search[]=x, ?per_page=-1) answers 422
     * instead of causing a database error.
     *
     * @param  array<string, mixed>  $rules  extra rules for this endpoint's own filters
     * @return array<string, mixed>
     */
    protected function validateListQuery(Request $request, array $rules = []): array
    {
        return $request->validate(array_merge([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sort' => ['sometimes', 'nullable', 'string', 'max:50'],
            'status' => ['sometimes', 'nullable', 'string', 'max:30'],
        ], $rules));
    }
}
