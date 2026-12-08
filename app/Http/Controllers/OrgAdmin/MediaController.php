<?php

namespace App\Http\Controllers\OrgAdmin;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Services\MediaLibrarySync;
use Illuminate\Http\Request;

class MediaController extends Controller
{
    public function index(Request $request)
    {
        $organization = auth()->user()->organization;

        $byCollection = Media::where('organization_id', $organization->id)
            ->selectRaw('collection, COUNT(*) as files, COALESCE(SUM(size), 0) as bytes, COALESCE(SUM(original_size), 0) as original_bytes')
            ->groupBy('collection')
            ->get()
            ->keyBy('collection');

        $used = (int) $byCollection->sum('bytes');
        $quotaBytes = (int) config('lms.storage_quota_mb') * 1024 * 1024;

        // Bytes saved by image optimization (only where we know the original size).
        $saved = (int) Media::where('organization_id', $organization->id)
            ->whereNotNull('original_size')
            ->whereColumn('original_size', '>', 'size')
            ->selectRaw('COALESCE(SUM(original_size - size), 0) as saved')
            ->value('saved');

        $files = Media::where('organization_id', $organization->id)
            ->with('uploader')
            ->when($request->filled('collection'), fn ($q) => $q->where('collection', $request->collection))
            ->when($request->filled('q'), fn ($q) => $q->where('original_name', 'like', '%' . $request->q . '%'))
            ->when($request->input('sort') === 'size', fn ($q) => $q->orderByDesc('size'), fn ($q) => $q->latest())
            ->paginate(30)
            ->withQueryString();

        return view('orgadmin.media.index', [
            'organization' => $organization,
            'byCollection' => $byCollection,
            'used' => $used,
            'quotaBytes' => $quotaBytes,
            'saved' => $saved,
            'files' => $files,
            'collections' => Media::COLLECTIONS,
        ]);
    }

    public function sync(MediaLibrarySync $sync)
    {
        $added = $sync->sync(auth()->user()->organization);

        return back()->with('success', $added
            ? "{$added} existing " . str('file')->plural($added) . ' added to the media library.'
            : 'Media library is already up to date.');
    }

    public function cleanup(MediaLibrarySync $sync)
    {
        $r = $sync->cleanup(auth()->user()->organization);
        $total = $r['missing'] + $r['abandoned'] + $r['orphaned'];

        return back()->with('success', $total
            ? "Cleaned up {$total} unused " . str('file')->plural($total) . ' (' . Media::formatBytes($r['bytes']) . ' freed).'
            : 'No unused files found.');
    }
}
