<?php

namespace App\Http\Controllers;

use App\Models\Feedback;
use App\Models\Project;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class FeedbackController extends Controller
{
    /**
     * Display a listing of the feedbacks.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            $query = Feedback::with(['project', 'fromUser.role', 'toUser.role']);
            
            if ($request->has('project_id')) {
                $query->where('project_id', $request->project_id);
            }
            if ($request->has('is_resolved')) {
                $query->where('is_resolved', $request->is_resolved);
            }

            return response()->json($query->latest()->get());
        }

        // Worker: only feedbacks from or to themselves
        return response()->json(
            Feedback::with(['project', 'fromUser.role', 'toUser.role'])
                ->where(function ($query) use ($user) {
                    $query->where('from_user_id', $user->id)
                          ->orWhere('to_user_id', $user->id);
                })
                ->latest()
                ->get()
        );
    }

    /**
     * Store a newly created feedback.
     */
    public function store(Request $request)
    {
        // Allowed for all authenticated users, but we validate sharing the project
        Gate::authorize('create', Feedback::class);

        $request->validate([
            'project_id' => 'required|exists:projects,id',
            'to_user_id' => 'required|exists:users,id',
            'message' => 'required|string|max:500',
        ]);

        $sender = $request->user();
        $receiver = User::findOrFail($request->to_user_id);
        $project = Project::findOrFail($request->project_id);

        // Validation logic:
        // 1. Sender (if worker) must be assigned to the project
        if (!$sender->isAdmin()) {
            $senderInProject = $project->workers()->where('users.id', $sender->id)->exists();
            if (!$senderInProject) {
                return response()->json([
                    'message' => 'Anda tidak terdaftar dalam proyek ini.'
                ], 403);
            }
        }

        // 2. Receiver (if worker) must be assigned to the project
        if (!$receiver->isAdmin()) {
            $receiverInProject = $project->workers()->where('users.id', $receiver->id)->exists();
            if (!$receiverInProject) {
                return response()->json([
                    'message' => 'Penerima feedback tidak terdaftar dalam proyek ini.'
                ], 403);
            }
        }

        $feedback = Feedback::create([
            'project_id' => $project->id,
            'from_user_id' => $sender->id,
            'to_user_id' => $receiver->id,
            'message' => $request->message,
            'is_resolved' => false,
        ]);

        ActivityLogService::log(
            'feedback.created',
            Feedback::class,
            $feedback->id,
            null,
            [
                'project_id' => $feedback->project_id,
                'from_user_id' => $feedback->from_user_id,
                'to_user_id' => $feedback->to_user_id,
                'message' => $feedback->message
            ]
        );

        return response()->json([
            'message' => 'Feedback berhasil dikirim.',
            'feedback' => $feedback->load(['project', 'fromUser', 'toUser'])
        ], 201);
    }

    /**
     * Resolve feedback (mark as resolved).
     */
    public function resolve(Request $request, Feedback $feedback)
    {
        Gate::authorize('resolve', $feedback);

        $oldValues = $feedback->toArray();
        $feedback->update(['is_resolved' => true]);

        ActivityLogService::log(
            'feedback.resolved',
            Feedback::class,
            $feedback->id,
            $oldValues,
            $feedback->toArray()
        );

        return response()->json([
            'message' => 'Feedback berhasil ditandai selesai.',
            'feedback' => $feedback->load(['project', 'fromUser', 'toUser'])
        ]);
    }
}
