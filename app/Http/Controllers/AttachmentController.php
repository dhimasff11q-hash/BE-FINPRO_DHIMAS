<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Task;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class AttachmentController extends Controller
{
    /**
     * Store a newly created attachment in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'task_id' => 'required|exists:tasks,id',
            'file' => 'required|file|mimes:mp4,png,jpg,jpeg,pdf,docx|max:51200', // max 50MB
        ]);

        $task = Task::findOrFail($request->task_id);

        // Authorize via TaskPolicy
        Gate::authorize('uploadAttachment', $task);

        $file = $request->file('file');
        
        // Save to public storage (storage/app/public/attachments)
        $path = $file->store('attachments', 'public');
        
        // Determine file type category based on extension
        $extension = strtolower($file->getClientOriginalExtension());
        // Map extensions to allowed database values
        $fileType = 'jpg';
        if (in_array($extension, ['mp4', 'png', 'jpg', 'jpeg', 'pdf', 'docx'])) {
            $fileType = $extension;
        }

        $attachment = Attachment::create([
            'task_id' => $task->id,
            'uploaded_by' => $request->user()->id,
            'file_path' => $path,
            'file_name' => $file->getClientOriginalName(),
            'file_type' => $fileType,
            'file_size' => $file->getSize(),
            'mime_type' => $file->getMimeType(),
        ]);

        ActivityLogService::log(
            'attachment.uploaded',
            Task::class,
            $task->id,
            null,
            [
                'attachment_id' => $attachment->id,
                'file_name' => $attachment->file_name,
                'file_path' => $attachment->file_path
            ]
        );

        return response()->json([
            'message' => 'File berhasil diunggah.',
            'attachment' => $attachment->load('uploader')
        ], 201);
    }

    /**
     * Remove the specified attachment from storage.
     */
    public function destroy(Request $request, Attachment $attachment)
    {
        $user = $request->user();

        // Authorize: Admin or the person who uploaded it
        if (!$user->isAdmin() && $attachment->uploaded_by !== $user->id) {
            return response()->json([
                'message' => 'Unauthorized. Anda tidak memiliki akses untuk menghapus file ini.'
            ], 403);
        }

        // Delete from local storage
        if (Storage::disk('public')->exists($attachment->file_path)) {
            Storage::disk('public')->delete($attachment->file_path);
        }

        $taskId = $attachment->task_id;
        $attachmentName = $attachment->file_name;
        $attachment->delete();

        ActivityLogService::log(
            'attachment.deleted',
            Task::class,
            $taskId,
            ['file_name' => $attachmentName]
        );

        return response()->json([
            'message' => 'File berhasil dihapus.'
        ]);
    }
}
