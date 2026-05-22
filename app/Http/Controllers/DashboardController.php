<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\Invoice;
use App\Models\Feedback;
use App\Models\ActivityLog;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * Get dashboard stats.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $cacheKey = 'dashboard_stats_user_' . $user->id . '_role_' . $user->role->name;

        // Force cache refresh if query parameter ?refresh=true is provided
        if ($request->query('refresh') === 'true') {
            Cache::forget($cacheKey);
        }

        $stats = Cache::remember($cacheKey, 300, function () use ($user) {
            if ($user->isAdmin()) {
                return $this->getAdminStats();
            } else {
                return $this->getWorkerStats($user);
            }
        });

        return response()->json($stats);
    }

    /**
     * Compile stats for Admin.
     */
    protected function getAdminStats(): array
    {
        $workerRole = Role::where('name', Role::WORKER)->first();

        // 1. Project stats
        $totalProjects = Project::count();
        $pendingApprovalProjects = Project::where('status_checking', 'pending')->count();
        $approvedProjects = Project::where('status_checking', 'acc')->count();

        // 2. Worker stats
        $totalWorkers = User::where('role_id', $workerRole->id)->count();
        $activeWorkers = User::where('role_id', $workerRole->id)->where('is_active', true)->count();

        // 3. Task stats
        $totalTasks = Task::count();
        $completedTasks = Task::where('status', 'completed')->count();
        $inProgressTasks = Task::where('status', 'in_progress')->count();
        $notStartedTasks = Task::where('status', 'not_started')->count();

        // 4. Financial stats
        $unpaidInvoicesSum = Invoice::whereIn('status', ['draft', 'uploaded'])->sum('total_amount');
        $paidInvoicesSum = Invoice::where('status', 'paid')->sum('total_amount');

        // 5. Category distribution
        $categories = ['carousel', 'video', 'mirror', 'tiktok', 'instagram', 'story'];
        $categoryDistribution = [];
        foreach ($categories as $cat) {
            $categoryDistribution[] = [
                'category' => $cat,
                'count' => Task::where('category', $cat)->count()
            ];
        }

        // 6. Recent activity logs (last 10)
        $recentLogs = ActivityLog::with('user')
            ->latest()
            ->limit(10)
            ->get()
            ->map(function ($log) {
                return [
                    'id' => $log->id,
                    'user_name' => $log->user ? $log->user->name : 'System',
                    'action' => $log->action,
                    'entity_type' => class_basename($log->entity_type),
                    'entity_id' => $log->entity_id,
                    'created_at' => $log->created_at ? $log->created_at->toIso8String() : null,
                ];
            });

        return [
            'role' => 'admin',
            'projects' => [
                'total' => $totalProjects,
                'pending_approval' => $pendingApprovalProjects,
                'approved' => $approvedProjects,
            ],
            'workers' => [
                'total' => $totalWorkers,
                'active' => $activeWorkers,
            ],
            'tasks' => [
                'total' => $totalTasks,
                'completed' => $completedTasks,
                'in_progress' => $inProgressTasks,
                'not_started' => $notStartedTasks,
            ],
            'finances' => [
                'total_pending_payout' => (float) $unpaidInvoicesSum,
                'total_paid' => (float) $paidInvoicesSum,
            ],
            'category_distribution' => $categoryDistribution,
            'recent_activities' => $recentLogs,
        ];
    }

    /**
     * Compile stats for Worker.
     */
    protected function getWorkerStats(User $worker): array
    {
        // 1. Projects
        $assignedProjectsCount = $worker->projects()->count();

        // 2. Tasks
        $totalTasks = Task::where('assigned_to', $worker->id)->count();
        $completedTasks = Task::where('assigned_to', $worker->id)->where('status', 'completed')->count();
        $inProgressTasks = Task::where('assigned_to', $worker->id)->where('status', 'in_progress')->count();
        $notStartedTasks = Task::where('assigned_to', $worker->id)->where('status', 'not_started')->count();

        // 3. Finances (Invoices)
        $unpaidInvoicesSum = Invoice::where('worker_id', $worker->id)
            ->whereIn('status', ['draft', 'uploaded'])
            ->sum('total_amount');
            
        $paidInvoicesSum = Invoice::where('worker_id', $worker->id)
            ->where('status', 'paid')
            ->sum('total_amount');

        // 4. Pending Feedbacks (directed to them and unresolved)
        $pendingFeedbacksCount = Feedback::where('to_user_id', $worker->id)
            ->where('is_resolved', false)
            ->count();

        // 5. Category distribution
        $categories = ['carousel', 'video', 'mirror', 'tiktok', 'instagram', 'story'];
        $categoryDistribution = [];
        foreach ($categories as $cat) {
            $categoryDistribution[] = [
                'category' => $cat,
                'count' => Task::where('assigned_to', $worker->id)->where('category', $cat)->count()
            ];
        }

        // 6. Recent activity logs (related to this worker's actions, last 10)
        $recentLogs = ActivityLog::where('user_id', $worker->id)
            ->latest()
            ->limit(10)
            ->get()
            ->map(function ($log) {
                return [
                    'id' => $log->id,
                    'user_name' => $worker->name,
                    'action' => $log->action,
                    'entity_type' => class_basename($log->entity_type),
                    'entity_id' => $log->entity_id,
                    'created_at' => $log->created_at ? $log->created_at->toIso8String() : null,
                ];
            });

        return [
            'role' => 'worker',
            'projects' => [
                'assigned_count' => $assignedProjectsCount,
            ],
            'tasks' => [
                'total' => $totalTasks,
                'completed' => $completedTasks,
                'in_progress' => $inProgressTasks,
                'not_started' => $notStartedTasks,
            ],
            'finances' => [
                'unpaid_earnings' => (float) $unpaidInvoicesSum,
                'paid_earnings' => (float) $paidInvoicesSum,
            ],
            'feedbacks' => [
                'pending_count' => $pendingFeedbacksCount,
            ],
            'category_distribution' => $categoryDistribution,
            'recent_activities' => $recentLogs,
        ];
    }
}
