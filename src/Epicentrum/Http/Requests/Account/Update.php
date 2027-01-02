<?php

declare(strict_types=1);

namespace Laravolt\Epicentrum\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Laravolt\Epicentrum\Repositories\RepositoryInterface;
use Laravolt\Epicentrum\Rules\AvailableStatus;

class Update extends FormRequest implements \Laravolt\Epicentrum\Contracts\Requests\Account\Update
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $id = request()->route('account');
        $user = app(RepositoryInterface::class)->findById($id);
        $status = $user->getRawOriginal('status');

        return [
            'name' => 'required|max:255',
            'email' => [
                'required',
                'email',
                Rule::unique(auth()->user()->getTable())->ignore($id),
            ],
            // An account without a status, or with one from an older list, can keep it.
            'status' => [blank($status) ? 'nullable' : 'required', new AvailableStatus($status)],
            'timezone' => 'required',
        ];
    }
}
