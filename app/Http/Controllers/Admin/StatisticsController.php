<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminPermission;
use App\Support\Csv;
use App\Support\Stats\GeoIpUpdateException;
use App\Support\Stats\GeoIpUpdater;
use App\Support\Stats\MaxMindGeoIp;
use App\Support\Stats\StatisticsPage;
use App\Support\Stats\StatisticsSettings;
use App\Support\Stats\Stats;
use App\Support\Stats\StatsPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 工作台 → 访问统计：查看 statistics.view，导出 CSV statistics.export；
 * 「设置」标签（MaxMind 国家数据库）查看要 settings.view，修改要 settings.update。
 */
class StatisticsController extends AdminController
{
    public function index(Request $request, StatisticsPage $page, MaxMindGeoIp $geoIp, StatisticsSettings $settings): View
    {
        $admin = $this->admin();
        abort_unless($admin->hasPermission(AdminPermission::StatisticsView), 403);

        $tabs = StatisticsPage::TABS;

        if (! $admin->hasPermission(AdminPermission::SettingsView)) {
            unset($tabs['settings']);
        }

        $tab = (string) $request->query('tab', 'overview');
        $tab = array_key_exists($tab, $tabs) ? $tab : 'overview';
        $period = StatsPeriod::fromRequest($request);
        $page = $page->forAdmin($admin);

        return view('admin.statistics.index', [
            'tabs' => $tabs,
            'tab' => $tab,
            'period' => $period,
            'data' => match ($tab) {
                'visitors' => $page->visitors($period),
                'products' => $page->products($period),
                'content' => $page->content($period),
                'quotes' => $page->quotes($period),
                'pdf' => $page->pdf($period),
                'settings' => [],
                default => $page->overview($period),
            },
            'hasData' => $page->report()->hasData(),
            'geo' => $geoIp->status(),
            'settings' => $settings,
            'canExport' => $admin->hasPermission(AdminPermission::StatisticsExport),
            'canEditSettings' => $admin->hasPermission(AdminPermission::SettingsUpdate),
            'canSeeSettings' => $admin->hasPermission(AdminPermission::SettingsView),
            'timezone' => Stats::timezone(),
        ]);
    }

    /**
     * Visitors online now, for the live list (refreshed every 30 seconds).
     */
    public function online(StatisticsPage $page): JsonResponse
    {
        abort_unless($this->admin()->hasPermission(AdminPermission::StatisticsView), 403);

        $rows = $page->onlineRows();

        return response()->json(['count' => $page->report()->onlineCount(), 'visitors' => $rows]);
    }

    public function export(Request $request, StatisticsPage $page): StreamedResponse
    {
        $admin = $this->admin();
        abort_unless($admin->hasPermission(AdminPermission::StatisticsView) && $admin->hasPermission(AdminPermission::StatisticsExport), 403);

        $tab = (string) $request->query('tab', 'overview');
        $period = StatsPeriod::fromRequest($request);
        $csv = $page->forAdmin($admin)->csv($tab, $period);
        $filename = "statistics-{$csv['name']}-{$period->fromDay()}-{$period->toDay()}.csv";

        return response()->streamDownload(function () use ($csv): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $csv['header'], escape: '');

            foreach ($csv['rows'] as $row) {
                Csv::write($out, $row, $csv['numeric']);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * MaxMind account for the country database. A new key is checked right away by
     * downloading the database.
     */
    public function updateSettings(Request $request, StatisticsSettings $settings, GeoIpUpdater $updater): RedirectResponse
    {
        abort_unless($this->admin()->hasPermission(AdminPermission::SettingsUpdate), 403);

        $back = redirect()->route('admin.statistics.index', ['tab' => 'settings']);

        if ($request->boolean('clear')) {
            $settings->clearCredentials();

            return $back->with('success', '已删除 MaxMind 账号。已下载的国家数据库继续使用，但不再自动更新，45 天后停用。');
        }

        $data = $request->validate([
            'maxmind_account_id' => ['required', 'string', 'regex:/^\d{1,12}$/'],
            'maxmind_license_key' => [$settings->licenseKey() === null ? 'required' : 'nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_]+$/'],
        ], [
            'maxmind_account_id.regex' => '账号 ID 是 MaxMind 账户页面上的一串数字。',
            'maxmind_license_key.regex' => '许可证密钥只包含字母、数字和下划线，请检查是否复制完整。',
        ], [
            'maxmind_account_id' => 'MaxMind 账号 ID',
            'maxmind_license_key' => '许可证密钥',
        ]);

        $key = filled($data['maxmind_license_key'] ?? null) ? trim($data['maxmind_license_key']) : null;
        $changed = $key !== null || $data['maxmind_account_id'] !== $settings->accountId();

        $settings->saveCredentials($data['maxmind_account_id'], $key);

        if (! $changed) {
            return $back->with('success', 'MaxMind 账号没有变化。');
        }

        try {
            $updater->update();
        } catch (GeoIpUpdateException $e) {
            return $back->with('warning', 'MaxMind 账号已保存，但下载国家数据库失败：'.$e->getMessage());
        }

        return $back->with('success', 'MaxMind 账号已保存，国家数据库已下载。以后每天自动检查更新。');
    }

    public function updateGeoIp(GeoIpUpdater $updater): RedirectResponse
    {
        abort_unless($this->admin()->hasPermission(AdminPermission::SettingsUpdate), 403);

        $back = redirect()->route('admin.statistics.index', ['tab' => 'settings']);

        try {
            $result = $updater->update();
        } catch (GeoIpUpdateException $e) {
            return $back->with('error', '下载国家数据库失败：'.$e->getMessage());
        }

        return $back->with('success', $result === 'updated' ? '国家数据库已更新到最新版本。' : '国家数据库已经是最新版本，不需要下载。');
    }
}
