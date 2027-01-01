<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\AutoAssignmentController;
use App\Http\Controllers\Api\V1\BulkTicketController;
use App\Http\Controllers\Api\V1\BusinessHoursController;
use App\Http\Controllers\Api\V1\CannedReplyController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\InboundEmailController;
use App\Http\Controllers\Api\V1\InvitationAcceptanceController;
use App\Http\Controllers\Api\V1\MessageAttachmentController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\NotificationPreferenceController;
use App\Http\Controllers\Api\V1\PortalController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\SlaPolicyController;
use App\Http\Controllers\Api\V1\TagController;
use App\Http\Controllers\Api\V1\TicketActivityController;
use App\Http\Controllers\Api\V1\TicketAssignmentController;
use App\Http\Controllers\Api\V1\TicketController;
use App\Http\Controllers\Api\V1\TicketMessageController;
use App\Http\Controllers\Api\V1\TicketPresenceController;
use App\Http\Controllers\Api\V1\TicketStatusController;
use App\Http\Controllers\Api\V1\TicketTagController;
use App\Http\Controllers\Api\V1\WorkspaceController;
use App\Http\Controllers\Api\V1\WorkspaceInvitationController;
use App\Http\Controllers\Api\V1\WorkspaceMemberController;
use App\Http\Controllers\Api\V1\WorkspaceOwnershipController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::prefix('auth')->name('auth.')->group(function () {
        Route::middleware('throttle:auth')->group(function () {
            Route::post('register', [AuthController::class, 'register'])->name('register');
            Route::post('login', [AuthController::class, 'login'])->name('login');
        });

        Route::middleware('auth:sanctum')->group(function () {
            Route::get('me', [AuthController::class, 'me'])->name('me');
            Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        });
    });

    Route::prefix('invitations/{token}')->name('invitations.')->middleware('throttle:auth')->group(function () {
        Route::get('/', [InvitationAcceptanceController::class, 'show'])->name('show');
        Route::post('register', [InvitationAcceptanceController::class, 'register'])->name('register');
        Route::post('accept', [InvitationAcceptanceController::class, 'accept'])
            ->middleware('auth:sanctum')
            ->name('accept');
    });

    // The public portal: no account needed, so each address gets only a few tickets a minute.
    Route::prefix('portal/{workspace}')->name('portal.')->group(function () {
        Route::get('/', [PortalController::class, 'show'])->name('show');
        Route::post('tickets', [PortalController::class, 'store'])
            ->middleware('throttle:portal')
            ->name('tickets.store');
    });

    // Signed by the mail provider rather than a user token.
    Route::post('inbound/email', InboundEmailController::class)
        ->middleware('throttle:inbound')
        ->name('inbound.email');

    Route::middleware('auth:sanctum')->group(function () {
        Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::get('profile/notifications', [NotificationPreferenceController::class, 'show'])->name('profile.notifications.show');
        Route::put('profile/notifications', [NotificationPreferenceController::class, 'update'])->name('profile.notifications.update');
        Route::put('profile/password', [ProfileController::class, 'password'])
            ->middleware('throttle:auth')
            ->name('profile.password');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('notifications/{id}/read', [NotificationController::class, 'read'])
            ->whereUuid('id')
            ->name('notifications.read');

        Route::apiResource('workspaces', WorkspaceController::class)->only(['index', 'store']);

        // Everything below acts inside one tenant and requires membership.
        Route::middleware('workspace.member')->group(function () {
            Route::apiResource('workspaces', WorkspaceController::class)->only(['show', 'update', 'destroy']);

            Route::prefix('workspaces/{workspace}')->name('workspaces.')->group(function () {
                Route::post('transfer-ownership', WorkspaceOwnershipController::class)->name('transfer-ownership');

                Route::get('members', [WorkspaceMemberController::class, 'index'])->name('members.index');
                Route::patch('members/{member}', [WorkspaceMemberController::class, 'update'])->name('members.update');
                Route::delete('members/{member}', [WorkspaceMemberController::class, 'destroy'])->name('members.destroy');

                Route::get('canned-replies', [CannedReplyController::class, 'index'])->name('canned-replies.index');
                Route::get('canned-replies/placeholders', [CannedReplyController::class, 'placeholders'])->name('canned-replies.placeholders');
                Route::post('canned-replies', [CannedReplyController::class, 'store'])->name('canned-replies.store');
                Route::scopeBindings()->group(function () {
                    Route::patch('canned-replies/{cannedReply}', [CannedReplyController::class, 'update'])->name('canned-replies.update');
                    Route::delete('canned-replies/{cannedReply}', [CannedReplyController::class, 'destroy'])->name('canned-replies.destroy');
                    Route::post('canned-replies/{cannedReply}/render', [CannedReplyController::class, 'render'])->name('canned-replies.render');
                });

                Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
                Route::scopeBindings()->group(function () {
                    Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
                    Route::patch('customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
                });

                Route::get('auto-assignment', [AutoAssignmentController::class, 'show'])->name('auto-assignment.show');
                Route::put('auto-assignment', [AutoAssignmentController::class, 'update'])->name('auto-assignment.update');
                Route::put('availability', [AutoAssignmentController::class, 'availability'])->name('availability.update');

                Route::get('business-hours', [BusinessHoursController::class, 'show'])->name('business-hours.show');
                Route::put('business-hours', [BusinessHoursController::class, 'update'])->name('business-hours.update');
                Route::delete('business-hours', [BusinessHoursController::class, 'destroy'])->name('business-hours.destroy');

                Route::get('sla-policies', [SlaPolicyController::class, 'index'])->name('sla-policies.index');
                Route::put('sla-policies', [SlaPolicyController::class, 'update'])->name('sla-policies.update');
                Route::delete('sla-policies', [SlaPolicyController::class, 'destroy'])->name('sla-policies.destroy');

                Route::get('tags', [TagController::class, 'index'])->name('tags.index');
                Route::post('tags', [TagController::class, 'store'])->name('tags.store');
                Route::scopeBindings()->group(function () {
                    Route::patch('tags/{tag}', [TagController::class, 'update'])->name('tags.update');
                    Route::delete('tags/{tag}', [TagController::class, 'destroy'])->name('tags.destroy');
                });

                Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
                Route::post('tickets', [TicketController::class, 'store'])->name('tickets.store');
                Route::post('tickets/bulk', BulkTicketController::class)->name('tickets.bulk');

                // Tickets are addressed by their number inside the workspace, e.g. /workspaces/acme/tickets/42.
                Route::scopeBindings()->group(function () {
                    Route::get('tickets/{ticket:number}', [TicketController::class, 'show'])->name('tickets.show');
                    Route::patch('tickets/{ticket:number}', [TicketController::class, 'update'])->name('tickets.update');
                    Route::delete('tickets/{ticket:number}', [TicketController::class, 'destroy'])->name('tickets.destroy');

                    Route::put('tickets/{ticket:number}/assignee', TicketAssignmentController::class)->name('tickets.assign');
                    Route::put('tickets/{ticket:number}/status', TicketStatusController::class)->name('tickets.status');
                    Route::put('tickets/{ticket:number}/tags', TicketTagController::class)->name('tickets.tags');
                    Route::get('tickets/{ticket:number}/activity', TicketActivityController::class)->name('tickets.activity');
                    Route::post('tickets/{ticket:number}/presence', [TicketPresenceController::class, 'store'])->name('tickets.presence.store');
                    Route::delete('tickets/{ticket:number}/presence', [TicketPresenceController::class, 'destroy'])->name('tickets.presence.destroy');

                    Route::get('tickets/{ticket:number}/messages', [TicketMessageController::class, 'index'])->name('tickets.messages.index');
                    Route::post('tickets/{ticket:number}/messages', [TicketMessageController::class, 'store'])->name('tickets.messages.store');
                    Route::get('tickets/{ticket:number}/attachments/{attachment}', MessageAttachmentController::class)
                        ->name('tickets.attachments.show');
                });

                Route::get('invitations', [WorkspaceInvitationController::class, 'index'])->name('invitations.index');
                Route::post('invitations', [WorkspaceInvitationController::class, 'store'])->name('invitations.store');
                Route::delete('invitations/{invitation}', [WorkspaceInvitationController::class, 'destroy'])->name('invitations.destroy');
            });
        });
    });
});
