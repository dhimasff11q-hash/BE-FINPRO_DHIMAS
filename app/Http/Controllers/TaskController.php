<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\Project;
use App\Models\User;
use App\Models\Role;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TaskController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            $query = Task::with(['project', 'assignee.role', 'attachments.uploader']);

            // Filters
            if ($request->has('project_id')) {
                $query->where('project_id', $request->project_id);
            }
            if ($request->has('assigned_to')) {
                $query->where('assigned_to', $request->assigned_to);
            }
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }
            if ($request->has('category')) {
                $query->where('category', $request->category);
            }

            return response()->json($query->latest()->get());
        }

        // Worker: only assigned tasks
        return response()->json(
            $user->tasks()->with(['project', 'assignee.role', 'attachments.uploader'])->latest()->get()
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        Gate::authorize('create', Task::class);

        $request->validate([
            'project_id' => 'required|exists:projects,id',
            'assigned_to' => 'required|exists:users,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'deadline' => 'required|date',
            'category' => 'required|in:carousel,video,mirror,tiktok,instagram,story',
            'priority' => 'required|in:low,medium,high,urgent',
            'has_voiceover' => 'boolean',
            'reference_link' => 'nullable|url',
            'caption' => 'nullable|string',
            'status_checking' => 'nullable|string',
            'revision_detail' => 'nullable|string',
        ]);

        // Validate that assigned_to is a worker and assign them to the project automatically if not already assigned
        $project = Project::findOrFail($request->project_id);
        $assignee = User::findOrFail($request->assigned_to);

        if (!$assignee->isWorker()) {
            return response()->json([
                'message' => 'User yang ditunjuk harus merupakan seorang worker.'
            ], 422);
        }

        $isAssigned = $project->workers()->where('users.id', $assignee->id)->exists();
        if (!$isAssigned) {
            $project->workers()->attach($assignee->id, ['assigned_at' => now()]);
            
            ActivityLogService::log(
                'project.workers_assigned',
                Project::class,
                $project->id,
                null,
                ['worker_id' => $assignee->id]
            );
        }

        $task = Task::create([
            'project_id' => $request->project_id,
            'assigned_to' => $request->assigned_to,
            'title' => $request->title,
            'description' => $request->description,
            'deadline' => $request->deadline,
            'category' => $request->category,
            'priority' => $request->priority,
            'has_voiceover' => $request->has_voiceover ?? false,
            'reference_link' => $request->reference_link,
            'caption' => $request->caption,
            'progress_percentage' => 0,
            'status' => 'not_started',
            'status_checking' => $request->status_checking,
            'revision_detail' => $request->revision_detail,
        ]);

        ActivityLogService::log(
            'task.created',
            Task::class,
            $task->id,
            null,
            $task->toArray()
        );

        return response()->json([
            'message' => 'Tugas berhasil dibuat.',
            'task' => $task->load(['project', 'assignee'])
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Task $task)
    {
        Gate::authorize('view', $task);

        return response()->json($task->load(['project', 'assignee.role', 'attachments.uploader']));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Task $task)
    {
        $user = $request->user();
        $oldValues = $task->toArray();

        if ($user->isAdmin()) {
            $request->validate([
                'title' => 'sometimes|required|string|max:255',
                'description' => 'nullable|string',
                'assigned_to' => 'sometimes|required|exists:users,id',
                'deadline' => 'sometimes|required|date',
                'category' => 'sometimes|required|in:carousel,video,mirror,tiktok,instagram,story',
                'priority' => 'sometimes|required|in:low,medium,high,urgent',
                'has_voiceover' => 'boolean',
                'reference_link' => 'nullable|url',
                'caption' => 'nullable|string',
                'progress_percentage' => 'sometimes|required|integer|between:0,100',
                'status' => 'sometimes|required|in:not_started,in_progress,completed',
                'status_checking' => 'nullable|string',
                'revision_detail' => 'nullable|string',
            ]);

            // Validate that assigned_to is a worker and assign them to the project automatically if not already assigned
            if ($request->has('assigned_to')) {
                $project = $task->project;
                $assignee = User::findOrFail($request->assigned_to);

                if (!$assignee->isWorker()) {
                    return response()->json([
                        'message' => 'User yang ditunjuk harus merupakan seorang worker.'
                    ], 422);
                }

                $isAssigned = $project->workers()->where('users.id', $assignee->id)->exists();
                if (!$isAssigned) {
                    $project->workers()->attach($assignee->id, ['assigned_at' => now()]);
                    
                    ActivityLogService::log(
                        'project.workers_assigned',
                        Project::class,
                        $project->id,
                        null,
                        ['worker_id' => $assignee->id]
                    );
                }
            }

            $updateData = $request->all();
            
            // Sync status and progress percentage
            if ($request->has('progress_percentage') && $request->progress_percentage == 100) {
                $updateData['status'] = 'completed';
            } elseif ($request->has('status') && $request->status == 'completed') {
                $updateData['progress_percentage'] = 100;
            }

            $task->update($updateData);

        } else {
            // Worker update path (Progress & content reference only)
            Gate::authorize('updateProgress', $task);

            $request->validate([
                'status' => 'sometimes|required|in:not_started,in_progress,completed',
                'progress_percentage' => 'sometimes|required|integer|between:0,100',
                'reference_link' => 'nullable|url',
                'caption' => 'nullable|string',
            ]);

            $updateData = $request->only(['status', 'progress_percentage', 'reference_link', 'caption']);

            // Sync status and progress percentage
            if (isset($updateData['progress_percentage']) && $updateData['progress_percentage'] == 100) {
                $updateData['status'] = 'completed';
            } elseif (isset($updateData['status']) && $updateData['status'] == 'completed') {
                $updateData['progress_percentage'] = 100;
            }

            $task->update($updateData);
        }

        ActivityLogService::log(
            'task.updated',
            Task::class,
            $task->id,
            $oldValues,
            $task->toArray()
        );

        return response()->json([
            'message' => 'Tugas berhasil diperbarui.',
            'task' => $task->load(['project', 'assignee'])
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Task $task)
    {
        Gate::authorize('delete', $task);

        $oldValues = $task->toArray();
        $task->delete();

        ActivityLogService::log(
            'task.deleted',
            Task::class,
            $task->id,
            $oldValues
        );

        return response()->json([
            'message' => 'Tugas berhasil dihapus.'
        ]);
    }
}
