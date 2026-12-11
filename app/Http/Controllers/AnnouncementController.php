<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AnnouncementController extends Controller
{
    public function index()
    {
        $announcements = Announcement::with(['creator', 'updater'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($announcements);
    }

    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'is_active' => 'boolean',
        ]);

        $announcement = Announcement::create([
            'title' => $request->title,
            'content' => $request->content,
            'is_active' => $request->is_active ?? true,
            'created_by' => Auth::id(),
        ]);

        return response()->json($announcement->load(['creator', 'updater']));
    }

    public function update(Request $request, Announcement $announcement)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'is_active' => 'boolean',
        ]);

        $announcement->update([
            'title' => $request->title,
            'content' => $request->content,
            'is_active' => $request->is_active ?? $announcement->is_active,
            'updated_by' => Auth::id(),
        ]);

        return response()->json($announcement->load(['creator', 'updater']));
    }

    public function destroy(Announcement $announcement)
    {
        $announcement->delete();

        return response()->json(['message' => 'Announcement deleted successfully']);
    }

    public function toggleActive(Announcement $announcement)
    {
        $announcement->update([
            'is_active' => !$announcement->is_active,
            'updated_by' => Auth::id(),
        ]);

        return response()->json($announcement->load(['creator', 'updater']));
    }

    public function getActiveForUser()
    {
        $announcements = Announcement::active()
            ->with(['creator'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($announcements);
    }
}
