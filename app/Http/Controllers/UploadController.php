<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\ScanProject;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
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

    public function scan(Request $request, Project $project, ScanProject $scanProject): Response
    {
        $this->authorize('view', $project);

        $request->validate([
            'server_id' => ['required', 'exists:servers,id'],
            'file' => ['required', 'file', 'mimes:zip', 'max:512000'],
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');

        // Extract ZIP to temp dir
        $tempDir = sys_get_temp_dir().'/servctl_upload_'.uniqid();
        mkdir($tempDir);

        $zip = new ZipArchive;
        if ($zip->open($file->getPathname()) === true) {
            $zip->extractTo($tempDir);
            $zip->close();
        }

        $plan = $scanProject->execute($tempDir);

        return Inertia::render('sites/new/plan', [
            'project' => $project,
            'plan' => $plan->toArray(),
            'source' => [
                'type' => 'zip',
                'server_id' => $request->input('server_id'),
                'domain' => $request->input('domain'),
            ],
        ]);
    }
}
