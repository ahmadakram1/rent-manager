<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ArabicAttributes;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRequest extends FormRequest
{
    use ArabicAttributes;

    public function authorize(): bool
    {
        return $this->user()?->is_admin === true;
    }

    public function rules(): array
    {
        $user = $this->route('user');
        $userId = $user instanceof User ? $user->id : null;

        return [
            'name' => ['required', 'string', 'max:80'],
            'username' => ['required', 'string', 'max:50', 'regex:/^[\p{L}\p{N}_-]+$/u', Rule::unique('users', 'username')->ignore($userId)],
            'password' => [$userId ? 'nullable' : 'required', 'string', 'min:8', 'max:255', 'confirmed'],
            'is_admin' => ['required', 'boolean'],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(Access::keys())],
            'property_ids' => ['array'],
            'property_ids.*' => ['integer', 'distinct', 'exists:properties,id'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $ids = $this->input('property_ids', []);
        if (! is_array($ids)) {
            $ids = [];
        }

        $this->merge([
            'property_ids' => array_values(array_unique(array_map(intval(...), $ids))),
        ]);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->boolean('is_admin')) {
                return;
            }

            $permissions = $this->input('permissions', []);
            $sections = is_array($permissions)
                ? array_intersect($permissions, array_keys(Access::all()))
                : [];

            if ($sections === []) {
                $validator->errors()->add('permissions', 'اختر قسمًا واحدًا على الأقل، أو اجعل المستخدم مديرًا.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'username.unique' => 'اسم المستخدم مستعمل.',
            'username.regex' => 'اسم المستخدم حروف وأرقام فقط، بدون مسافات.',
            'password.min' => 'كلمة المرور 8 أحرف على الأقل.',
            'password.confirmed' => 'تأكيد كلمة المرور غير مطابق.',
            'property_ids.*.exists' => 'أحد العقارات المحددة غير موجود.',
            'property_ids.*.integer' => 'العقار غير صالح.',
        ];
    }
}
