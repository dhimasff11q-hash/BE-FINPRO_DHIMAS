<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ActivityLogController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// Public Authentication Route
Route::post('/login', [AuthController::class, 'login']);
Route::post('/register', [AuthController::class, 'registerPublic']);

// Authenticated Routes
Route::middleware('auth:sanctum')->group(function () {
    
    // User Profile & Logout
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    
    // Shared Dashboard Stats
    Route::get('/dashboard', [DashboardController::class, 'index']);
    
    // Project Routes (View is shared, CRUD is Admin only)
    Route::get('/projects', [ProjectController::class, 'index']);
    Route::get('/projects/{project}', [ProjectController::class, 'show']);
    
    // Task Routes (View/Update progress shared, CRUD is Admin only)
    Route::get('/tasks', [TaskController::class, 'index']);
    Route::get('/tasks/{task}', [TaskController::class, 'show']);
    Route::put('/tasks/{task}', [TaskController::class, 'update']); // update details for Admin, update progress for Worker

    // Attachment Routes (Shared, authorized in Controller/Policy)
    Route::post('/attachments', [AttachmentController::class, 'store']);
    Route::delete('/attachments/{attachment}', [AttachmentController::class, 'destroy']);

    // Invoice Routes (Worker can view own, Admin can manage)
    Route::get('/invoices', [InvoiceController::class, 'index']);
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show']);

    // Feedback Routes (Shared)
    Route::get('/feedbacks', [FeedbackController::class, 'index']);
    Route::post('/feedbacks', [FeedbackController::class, 'store']);
    Route::put('/feedbacks/{feedback}/resolve', [FeedbackController::class, 'resolve']);

    // ==========================================
    // ADMIN-ONLY ROUTES
    // ==========================================
    Route::middleware('role:admin')->group(function () {
        
        // Worker Registration
        Route::post('/register-worker', [AuthController::class, 'register']);
        
        // User Management
        Route::get('/users', [UserController::class, 'index']);
        Route::put('/users/{user}', [UserController::class, 'update']);
        Route::delete('/users/{user}', [UserController::class, 'destroy']);
        Route::get('/workers', [UserController::class, 'listWorkers']); // helper endpoint
        
        // Project Management CRUD
        Route::post('/projects', [ProjectController::class, 'store']);
        Route::put('/projects/{project}', [ProjectController::class, 'update']);
        Route::delete('/projects/{project}', [ProjectController::class, 'destroy']);
        Route::post('/projects/{project}/assign', [ProjectController::class, 'assignWorkers']);
        
        // Task Management CRUD
        Route::post('/tasks', [TaskController::class, 'store']);
        Route::delete('/tasks/{task}', [TaskController::class, 'destroy']);
        
        // Invoice Management CRUD & File Upload
        Route::post('/invoices/calculate', [InvoiceController::class, 'calculatePending']);
        Route::post('/invoices', [InvoiceController::class, 'store']);
        Route::post('/invoices/{invoice}/upload', [InvoiceController::class, 'uploadPDF']);
        Route::put('/invoices/{invoice}/status', [InvoiceController::class, 'updateStatus']);
        Route::delete('/invoices/{invoice}', [InvoiceController::class, 'destroy']);
        
        // Audit Logs
        Route::get('/logs', [ActivityLogController::class, 'index']);
    });
});
