<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * 后台添加和编辑客户账号（客户管理）。创建时选择密码方式：发邀请邮件让客户自己设置，或者由管理员设置初始密码。
 * 编辑时不能改密码（需要时发送重置密码邮件）。
 */
class CustomerRequest extends FormRequest
{
    public const PASSWORD_MODES = ['invite', 'password'];

    public function authorize(): bool
    {
        $customer = $this->customer();

        return $customer
            ? (bool) $this->user('admin')?->can('update', $customer)
            : (bool) $this->user('admin')?->can('create', User::class);
    }

    public function customer(): ?User
    {
        $customer = $this->route('user');

        return $customer instanceof User ? $customer : null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : $this->input('email'),
            'country_code' => is_string($this->input('country_code')) ? strtoupper(trim($this->input('country_code'))) : $this->input('country_code'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->customer() === null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)->ignore($this->customer()?->id)],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+()\-.\s]{5,32}$/'],
            'company' => ['nullable', 'string', 'max:255'],
            'country_code' => ['nullable', Rule::in(array_keys(config('countries')))],
            'admin_note' => ['nullable', 'string', 'max:2000'],
            ...($creating ? [
                'password_mode' => ['required', Rule::in(self::PASSWORD_MODES)],
                'password' => ['exclude_unless:password_mode,password', 'required', 'confirmed', Password::defaults()],
                'send_welcome' => ['nullable', 'boolean'],
            ] : [
                'is_active' => ['nullable', 'boolean'],
            ]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => '这个邮箱已经有客户账号了。',
            'phone.regex' => '电话只能包含数字、空格和 + - ( ) .，例如 +1 415 555 0100。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => '姓名',
            'email' => '邮箱',
            'phone' => '电话',
            'company' => '公司',
            'country_code' => '国家 / 地区',
            'admin_note' => '内部备注',
            'password_mode' => '密码方式',
            'password' => '初始密码',
            'password_confirmation' => '再次输入密码',
            'send_welcome' => '开户通知邮件',
        ];
    }

    /**
     * 可以批量填写的资料（姓名、邮箱、电话、公司、国家）。
     *
     * @return array<string, mixed>
     */
    public function profileData(): array
    {
        $data = $this->safe()->only(['name', 'email', 'phone', 'company', 'country_code']);

        foreach (['phone', 'company', 'country_code'] as $field) {
            $data[$field] = filled($data[$field] ?? null) ? trim((string) $data[$field]) : null;
        }

        $data['name'] = trim((string) $data['name']);

        return $data;
    }

    public function adminNote(): ?string
    {
        return filled($this->validated('admin_note')) ? trim((string) $this->validated('admin_note')) : null;
    }

    public function invites(): bool
    {
        return $this->validated('password_mode') === 'invite';
    }
}
