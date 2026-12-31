<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminPermission;
use App\Http\Requests\Admin\StoreSettingsRequest;
use App\Mail\TestMail;
use App\Models\Admin;
use App\Support\Admin\MailDiagnostics;
use App\Support\MainMenu;
use App\Support\SiteLayout;
use App\Support\StoreSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\View;
use Throwable;

/**
 * 店铺设置：按标签分组（StoreSettingsRequest::TABS），所有标签是同一个表单。
 */
class StoreSettingsController extends AdminController
{
    public function edit(Request $request, StoreSettings $settings, SiteLayout $layout, MainMenu $menu, MailDiagnostics $mail): View
    {
        $this->authorizeSettings(AdminPermission::SettingsView);

        $values = $settings->all();
        $values['display_currencies'] = array_values(array_filter(explode(',', (string) $values['display_currencies'])));

        // 校验错误（ShareErrorsFromSession 共享给视图的 ViewErrorBag）
        $errors = view()->shared('errors');
        $errors = $errors instanceof ViewErrorBag ? $errors : null;
        $testMailFailed = $request->session()->has('test_mail_error') || ($errors?->getBag('testMail')->any() ?? false);

        return view('admin.settings.edit', [
            'settings' => $values,
            'layout' => $layout,
            'tab' => $testMailFailed ? 'mail' : StoreSettingsRequest::initialTab($errors?->getBag('default')->keys() ?? [], $request->query('tab')),
            'readonly' => ! $this->admin()->hasPermission(AdminPermission::SettingsUpdate),
            // 升级后还没运行 php artisan migrate 时没有 menu_items 表，页面照常打开并提示
            'menuInstalled' => $menuInstalled = MainMenu::installed(),
            'menuPreview' => $menuInstalled ? $menu->tree(includeHidden: true) : [],
            'mail' => $mail->mailer(),
            'queueChecks' => $mail->queueChecks($mail->queueHealth()),
            'security' => $mail->securityChecks(),
        ]);
    }

    public function update(StoreSettingsRequest $request, StoreSettings $settings): RedirectResponse
    {
        $settings->save($request->settingsData());

        return redirect()->route('admin.settings.edit', ['tab' => $request->tab()])->with('success', '店铺设置已保存。');
    }

    /**
     * 用当前 .env 里的邮件配置同步发一封测试邮件，失败时显示原因。
     */
    public function testMail(Request $request): RedirectResponse
    {
        $this->authorizeSettings(AdminPermission::SettingsUpdate);

        $admin = $this->admin();
        $to = $request->validateWithBag('testMail', [
            'test_email' => ['nullable', 'email', 'max:255'],
        ], [], ['test_email' => '收件邮箱'])['test_email'] ?? $admin->email;

        $back = redirect()->route('admin.settings.edit', ['tab' => 'mail']);

        try {
            Mail::to($to)->send(new TestMail($admin instanceof Admin ? $admin->name : ''));
        } catch (Throwable $e) {
            report($e);

            return $back->with('test_mail_error', '发送失败：'.MailDiagnostics::safeMessage($e));
        }

        return $back->with('success', "测试邮件已发送到 {$to}，请到收件箱（以及垃圾邮件箱）查收。");
    }

    private function authorizeSettings(AdminPermission $permission): void
    {
        abort_unless($this->admin()->hasPermission($permission), 403);
    }
}
