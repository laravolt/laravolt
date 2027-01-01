<?php

declare(strict_types=1);

namespace Laravolt\Lookup\Requests\Lookup;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Laravolt\Lookup\Models\Lookup;

class Update extends FormRequest
{
    public function rules()
    {
        $table = (new Lookup())->getTable();
        $parent = config('laravolt.lookup.collections.'.request()->route('lookup')->category.'.parent');
        return [
            'collection' => [],
            // Only a row of the parent collection, when there is one.
            'parent_key' => ['nullable', Rule::exists($table, 'lookup_key')->where('category', (string) $parent)],
            'lookup_key' => ['required', (new Unique($table, 'lookup_key'))->ignore(request()->route('lookup')->getKey())],
            'lookup_value' => ['required'],
        ];
    }
}
