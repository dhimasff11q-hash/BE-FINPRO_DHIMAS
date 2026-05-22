<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Task;
use App\Models\Project;
use Exception;

class InvoiceService
{
    /**
     * Calculate invoice amount details for a worker in a project.
     */
    public function calculateAmountDetails(int $workerId, int $projectId): array
    {
        $totalCompleted = Task::where('project_id', $projectId)
            ->where('assigned_to', $workerId)
            ->where('status', 'completed')
            ->count();

        // Sum previous invoice amounts for this worker in this project
        $previousInvoicesTotal = Invoice::where('project_id', $projectId)
            ->where('worker_id', $workerId)
            ->sum('total_amount');

        $previouslyInvoicedCount = (int) ($previousInvoicesTotal / 50000);

        $pendingCount = $totalCompleted - $previouslyInvoicedCount;
        if ($pendingCount < 0) {
            $pendingCount = 0;
        }

        $amount = $pendingCount * 50000;

        return [
            'total_completed_tasks' => $totalCompleted,
            'previously_invoiced_tasks' => $previouslyInvoicedCount,
            'pending_tasks_count' => $pendingCount,
            'amount' => (float) $amount,
        ];
    }

    /**
     * Generate a new draft invoice.
     */
    public function generateDraft(int $workerId, int $projectId): Invoice
    {
        // Verify worker is assigned to the project
        $project = Project::findOrFail($projectId);
        $isAssigned = $project->workers()->where('users.id', $workerId)->exists();
        if (!$isAssigned) {
            throw new Exception("Worker is not assigned to this project.");
        }

        $details = $this->calculateAmountDetails($workerId, $projectId);

        if ($details['amount'] <= 0) {
            throw new Exception("No pending completed tasks to invoice for this worker in this project.");
        }

        return Invoice::create([
            'project_id' => $projectId,
            'worker_id' => $workerId,
            'total_amount' => $details['amount'],
            'status' => 'draft',
        ]);
    }
}
