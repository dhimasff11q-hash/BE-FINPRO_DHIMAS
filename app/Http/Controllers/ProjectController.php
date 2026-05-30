<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use App\Models\Role;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProjectController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            $query = Project::with(['workers', 'tasks.assignee', 'tasks.attachments.uploader'])->withCount('workers');
            
            // Optional filter by status_checking
            if ($request->filled('status_checking')) {
                $query->where('status_checking', $request->status_checking);
            }
            
            // Search
            if ($request->filled('search')) {
                $query->where(function ($q) use ($request) {
                    $q->where('name', 'like', '%' . $request->search . '%')
                      ->orWhere('client_name', 'like', '%' . $request->search . '%');
                });
            }

            if ($request->query('paginate') === 'true') {
                return response()->json($query->latest()->paginate(10));
            }

            return response()->json($query->latest()->get());
        }

        // Worker: only assigned projects
        $query = $user->projects()->with(['workers', 'tasks.assignee', 'tasks.attachments.uploader'])->withCount('workers');

        if ($request->query('paginate') === 'true') {
            return response()->json($query->latest()->paginate(10));
        }

        return response()->json($query->latest()->get());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        Gate::authorize('create', Project::class);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'client_name' => 'required|string|max:255',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'reference_link' => 'nullable|string|max:1000',
        ]);

        $project = Project::create($validated);

        ActivityLogService::log(
            'project.created',
            Project::class,
            $project->id,
            null,
            $project->toArray()
        );

        return response()->json([
            'message' => 'Proyek berhasil dibuat.',
            'project' => $project
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Project $project)
    {
        Gate::authorize('view', $project);

        return response()->json(
            $project->load([
                'workers.role',
                'tasks' => function ($query) {
                    $query->with(['assignee.role', 'attachments.uploader'])->latest();
                }
            ])
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Project $project)
    {
        Gate::authorize('update', $project);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'client_name' => 'required|string|max:255',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'status_checking' => 'required|in:pending,acc,not_acc',
            'reference_link' => 'nullable|string|max:1000',
        ]);

        $oldValues = $project->toArray();
        $project->update($validated);

        ActivityLogService::log(
            'project.updated',
            Project::class,
            $project->id,
            $oldValues,
            $project->toArray()
        );

        return response()->json([
            'message' => 'Proyek berhasil diperbarui.',
            'project' => $project
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Project $project)
    {
        Gate::authorize('delete', $project);

        $oldValues = $project->toArray();
        $project->delete();

        ActivityLogService::log(
            'project.deleted',
            Project::class,
            $project->id,
            $oldValues
        );

        return response()->json([
            'message' => 'Proyek berhasil dihapus.'
        ]);
    }

    /**
     * Assign workers to a project.
     */
    public function assignWorkers(Request $request, Project $project)
    {
        Gate::authorize('update', $project);

        $request->validate([
            'worker_ids' => 'required|array',
            'worker_ids.*' => 'exists:users,id',
        ]);

        // Validate that all worker_ids have the worker role
        $workerRole = Role::where('name', Role::WORKER)->first();
        $workersCount = User::whereIn('id', $request->worker_ids)
            ->where('role_id', $workerRole->id)
            ->count();

        if ($workersCount !== count(array_unique($request->worker_ids))) {
            return response()->json([
                'message' => 'Satu atau lebih user ID bukan merupakan worker.'
            ], 422);
        }

        $oldWorkers = $project->workers()->pluck('users.id')->toArray();
        $project->workers()->sync($request->worker_ids);

        ActivityLogService::log(
            'project.workers_assigned',
            Project::class,
            $project->id,
            ['worker_ids' => $oldWorkers],
            ['worker_ids' => $request->worker_ids]
        );

        return response()->json([
            'message' => 'Worker berhasil ditugaskan ke proyek.',
            'workers' => $project->workers()->get()
        ]);
    }
}
