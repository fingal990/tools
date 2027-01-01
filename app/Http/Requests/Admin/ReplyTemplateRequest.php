<?php

namespace App\Http\Requests\Admin;

use App\Models\ReplyTemplate;
use Illuminate\Foundation\Http\FormRequest;

class ReplyTemplateRequest extends FormRequest
{
    /**
     * 权限在校验之前检查：没有权限时直接 403，不显示表单错误。
     */
    public function authorize(): bool
    {
        $record = $this->route('reply_template');

        return $record instanceof ReplyTemplate
            ? (bool) $this->user('admin')?->can('update', $record)
            : (bool) $this->user('admin')?->can('create', ReplyTemplate::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
            'is_active' => ['boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => '模板名称',
            'subject' => '邮件主题',
            'body' => '正文',
            'is_active' => '启用',
            'sort' => '排序',
        ];
    }

    /**
     * 排序留空时排在最后。正文的换行统一成 \n（浏览器提交的是 \r\n）。
     *
     * @return array{name: string, subject: string, body: string, is_active: bool, sort: int}
     */
    public function templateData(): array
    {
        return [
            'name' => trim((string) $this->input('name')),
            'subject' => trim((string) $this->input('subject')),
            'body' => str_replace("\r\n", "\n", (string) $this->input('body')),
            'is_active' => $this->boolean('is_active'),
            'sort' => $this->filled('sort') ? (int) $this->input('sort') : ReplyTemplate::nextSort(),
        ];
    }
}
