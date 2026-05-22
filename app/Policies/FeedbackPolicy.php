<?php

namespace App\Policies;

use App\Models\Feedback;
use App\Models\User;

class FeedbackPolicy
{
    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Feedback $feedback): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $feedback->from_user_id === $user->id || 
               $feedback->to_user_id === $user->id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return true; // Validated in Controller (must share a project)
    }

    /**
     * Determine whether the user can resolve the feedback.
     */
    public function resolve(User $user, Feedback $feedback): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        // Only the receiver of the feedback can resolve it
        return $feedback->to_user_id === $user->id;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Feedback $feedback): bool
    {
        return $user->isAdmin();
    }
}
