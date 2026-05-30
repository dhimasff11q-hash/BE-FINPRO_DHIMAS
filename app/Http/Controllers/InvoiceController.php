<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\InvoiceService;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class InvoiceController extends Controller
{
    protected $invoiceService;

    public function __construct(InvoiceService $invoiceService)
    {
        $this->invoiceService = $invoiceService;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            $query = Invoice::with(['project', 'worker', 'admin']);
            
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }
            if ($request->has('project_id')) {
                $query->where('project_id', $request->project_id);
            }
            if ($request->has('worker_id')) {
                $query->where('worker_id', $request->worker_id);
            }

            return response()->json($query->latest()->get());
        }

        // Worker: only own invoices
        return response()->json(
            $user->invoices()->with(['project', 'worker', 'admin'])->latest()->get()
        );
    }

    /**
     * Calculate pending payment before creating draft.
     */
    public function calculatePending(Request $request)
    {
        Gate::authorize('create', Invoice::class);

        $request->validate([
            'worker_id' => 'required|exists:users,id',
            'project_id' => 'required|exists:projects,id',
        ]);

        try {
            $details = $this->invoiceService->calculateAmountDetails($request->worker_id, $request->project_id);
            return response()->json($details);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }

    /**
     * Store a newly created draft invoice.
     */
    public function store(Request $request)
    {
        Gate::authorize('create', Invoice::class);

        $request->validate([
            'worker_id' => 'required|exists:users,id',
            'project_id' => 'required|exists:projects,id',
        ]);

        $user = $request->user();
        if (!$user->isAdmin() && (int)$request->worker_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized. Workers can only generate invoices for themselves.'], 403);
        }

        try {
            $invoice = $this->invoiceService->generateDraft($request->worker_id, $request->project_id);

            ActivityLogService::log(
                'invoice.created',
                Invoice::class,
                $invoice->id,
                null,
                $invoice->toArray()
            );

            return response()->json([
                'message' => 'Draf Invoice berhasil dibuat.',
                'invoice' => $invoice->load(['project', 'worker'])
            ], 201);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }

    /**
     * Upload Invoice PDF.
     */
    public function uploadPDF(Request $request, Invoice $invoice)
    {
        Gate::authorize('update', $invoice);

        $request->validate([
            'file' => 'required|file|mimes:pdf|max:10240', // max 10MB
        ]);

        $file = $request->file('file');
        
        // Delete old file if exists
        if ($invoice->file_path && Storage::disk('public')->exists($invoice->file_path)) {
            Storage::disk('public')->delete($invoice->file_path);
        }

        // Store new PDF
        $path = $file->store('invoices', 'public');

        $oldValues = $invoice->toArray();

        $invoice->update([
            'file_path' => $path,
            'status' => 'uploaded',
            'uploaded_by' => $request->user()->id,
            'uploaded_at' => now(),
        ]);

        ActivityLogService::log(
            'invoice.pdf_uploaded',
            Invoice::class,
            $invoice->id,
            $oldValues,
            $invoice->toArray()
        );

        return response()->json([
            'message' => 'PDF Invoice berhasil diunggah.',
            'invoice' => $invoice->load(['project', 'worker', 'admin'])
        ]);
    }

    /**
     * Update invoice status (e.g. Paid).
     */
    public function updateStatus(Request $request, Invoice $invoice)
    {
        Gate::authorize('update', $invoice);

        $request->validate([
            'status' => 'required|in:draft,uploaded,paid',
        ]);

        $oldValues = $invoice->toArray();
        $invoice->update(['status' => $request->status]);

        ActivityLogService::log(
            'invoice.status_updated',
            Invoice::class,
            $invoice->id,
            $oldValues,
            $invoice->toArray()
        );

        return response()->json([
            'message' => 'Status Invoice berhasil diperbarui.',
            'invoice' => $invoice->load(['project', 'worker', 'admin'])
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(Invoice $invoice)
    {
        Gate::authorize('view', $invoice);

        return response()->json($invoice->load(['project', 'worker', 'admin']));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Invoice $invoice)
    {
        Gate::authorize('delete', $invoice);

        // Delete associated PDF if exists
        if ($invoice->file_path && Storage::disk('public')->exists($invoice->file_path)) {
            Storage::disk('public')->delete($invoice->file_path);
        }

        $oldValues = $invoice->toArray();
        $invoice->delete();

        ActivityLogService::log(
            'invoice.deleted',
            Invoice::class,
            $invoice->id,
            $oldValues
        );

        return response()->json([
            'message' => 'Invoice berhasil dihapus.'
        ]);
    }
}
