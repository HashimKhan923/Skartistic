<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ComplianceItem;
use App\Models\Expense;
use App\Models\File;
use App\Models\Project;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Files on clients and projects. Access follows the record the file belongs to. */
class FileController extends Controller
{
    public function store(Request $request, string $type, int $id)
    {
        $record = ['client' => Client::class, 'project' => Project::class, 'expense' => Expense::class, 'compliance' => ComplianceItem::class][$type]::findOrFail($id);
        abort_unless($record->isVisibleTo($request->user()), 404);
        $section = $record->accessSection();
        abort_unless($request->user()->allowed("$section.upload"), 403);
        $request->validate([
            'file'     => ['required', 'file', 'max:20480', 'mimes:'.config('access.file_types'), 'extensions:'.config('access.file_types')],
            'category' => ['required', Rule::in(array_keys(config('access.file_categories')))],
        ], ['file.max' => 'Files can be up to 20 MB.', 'file.uploaded' => 'The upload failed. The file may be larger than the server allows.']);

        $upload = $request->file('file');
        $record->files()->create([
            'name' => Str::limit($upload->getClientOriginalName(), 200, ''), 'category' => $request->input('category'), 'path' => $upload->store("files/$section", 'local'),
            'mime' => $upload->getMimeType(), 'size' => $upload->getSize(), 'uploaded_by' => $request->user()->id,
        ]);

        return back()->with('success', 'File uploaded.');
    }

    public function download(File $file)
    {
        $this->check($file, 'download');
        abort_unless(Storage::disk('local')->exists($file->path), 404);
        Audit::record('downloaded', $file);

        return Storage::disk('local')->download($file->path, $file->name, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function destroy(File $file)
    {
        $this->check($file, 'delete');
        $file->delete();

        return back()->with('success', 'File deleted.');
    }

    private function check(File $file, string $action): void
    {
        $user = auth()->user();
        abort_unless($file->subject?->isVisibleTo($user), 404);
        abort_unless($user->allowed($file->subject->accessSection().'.'.$action), 403);
    }
}
