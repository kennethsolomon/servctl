<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\ScanProject;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use ZipArchive;

final class UploadController extends Controller
{
    public function show(Request $request, Project $project): Response
    {
        $this->authorize('view', $project);

        return Inertia::render('sites/new/upload', [
            'project' => $project,
            'servers' => $request->user()->servers()->latest()->get(),
        ]);
    }

    public function scan(Request $request, Project $project, ScanProject $scanProject): RedirectResponse
    {
        $this->authorize('view', $project);

        $request->validate([
            'server_id' => ['required', Rule::exists('servers', 'id')->where('user_id', $request->user()?->id)],
            'file' => ['required', 'file', 'mimes:zip', 'max:512000'],
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');

        // Extract ZIP to temp dir
        $tempDir = sys_get_temp_dir().'/servctl_upload_'.uniqid('', true);
        if (! mkdir($tempDir, 0755, true)) {
            abort(500, 'Failed to create temporary directory for scanning.');
        }

        try {
            $zip = new ZipArchive;
            if ($zip->open($file->getPathname()) === true) {
                // Zip slip prevention — reject entries with absolute paths or traversal sequences
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = $zip->getNameIndex($i);
                    if ($name !== false && (str_starts_with($name, '/') || str_contains($name, '..'))) {
                        $zip->close();
                        abort(422, 'The uploaded ZIP contains invalid file paths.');
                    }
                }
                $zip->extractTo($tempDir);
                $zip->close();
            }

            $plan = $scanProject->execute($tempDir);
        } finally {
            // Belt-and-suspenders: clean up if scanProject didn't (e.g., zip validation threw before execute)
            if (is_dir($tempDir)) {
                File::deleteDirectory($tempDir);
            }
        }

        return redirect()->route('projects.sites.plan', $project)->with('plan_data', [
            'plan' => $plan->toArray(),
            'source' => [
                'type' => 'zip',
                'server_id' => $request->input('server_id'),
                'domain' => $request->input('domain'),
            ],
        ]);
    }
}
