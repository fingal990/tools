<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\ProjectCase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Project Case section: installed LED screens.
 */
class ProjectController extends Controller
{
    public function index(Request $request): View
    {
        $applications = ProjectCase::query()->active()->whereNotNull('application')->distinct()->orderBy('application')->pluck('application');
        $application = (string) $request->query('application');
        $application = $applications->contains($application) ? $application : null;

        return view('storefront.projects.index', [
            'cases' => ProjectCase::query()->active()
                ->when($application, fn ($q) => $q->where('application', $application))
                ->ordered()
                ->paginate(12)
                ->withQueryString(),
            'applications' => $applications,
            'application' => $application,
        ]);
    }

    public function show(ProjectCase $case): View
    {
        abort_unless($case->is_active, 404);

        return view('storefront.projects.show', [
            'case' => $case,
            'content' => Str::sanitizeHtml((string) ($case->localized('content') ?? '')),
            'products' => $case->products()->active()->with('variants')->get(),
            'more' => ProjectCase::query()->active()->whereKeyNot($case->id)
                ->when($case->application, fn ($q) => $q->orderByRaw('application = ? desc', [$case->application]))
                ->ordered()->limit(3)->get(),
        ]);
    }
}
