<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\{Auth, DB, Gate};

final class FinanceWorkflowAccess
{
    /** All environments use the normal unified ERP finance workflow. */
    public static function normalErpMode(): bool
    {
        return true;
    }

    /** Unified finance service access. */
    public static function mergedWriterAllowed(): bool
    {
        return FinanceConnectionGuard::isAllowed();
    }

    /** No separate finance mode is selectable. */
    public static function selected(): bool
    {
        return false;
    }

    public static function enabled(): bool
    {
        return self::mergedWriterAllowed();
    }

    public static function authorize(int $projectId): void
    {
        abort_unless(self::mergedWriterAllowed(), 409, 'Finance connection is not configured.');
        FinanceConnectionGuard::assertAllowed();
        $user = Auth::user();
        abort_unless($user && $projectId > 0, 403);
        self::authorizeAction($user, 'finance-post');
        // This ERP has a project selector. A permitted finance user may work in
        // any selected active project; the route's granular permission remains
        // mandatory, and every finance query/write is scoped to $projectId.
        abort_unless((int) getSelectedTown() === $projectId, 403);
        abort_unless(DB::table('projects')->where('id', $projectId)->where('is_active', 1)->exists(), 403);
    }

    /**
     * Mobile callers have no browser project cookie. Resolve project access
     * from the authenticated user's active project assignment, then retain
     * the same finance action permission and connection checks as web.
     */
    public static function authorizeMobile(int $projectId): void
    {
        abort_unless(self::mergedWriterAllowed(), 409, 'Finance connection is not configured.');
        FinanceConnectionGuard::assertAllowed();
        $user = Auth::user();
        abort_unless($user && $projectId > 0, 403);
        self::authorizeAction($user, 'finance-post');
        abort_unless($user->hasRole('superadmin') || (int) $user->project_id === $projectId, 403);
        abort_unless(DB::table('projects')->where('id', $projectId)->where('is_active', 1)->exists(), 403);
    }

    public static function authorizeRead(int $projectId): void
    {
        abort_unless(self::mergedWriterAllowed(), 409, 'Finance connection is not configured.');
        FinanceConnectionGuard::assertAllowed();
        $user = Auth::user();
        abort_unless($user && $projectId > 0, 403);
        self::authorizeAction($user, 'finance-read');
        // This ERP has a project selector. A permitted finance user may work in
        // any selected active project; the route's granular permission remains
        // mandatory, and every finance query/write is scoped to $projectId.
        abort_unless((int) getSelectedTown() === $projectId, 403);
        abort_unless(DB::table('projects')->where('id', $projectId)->where('is_active', 1)->exists(), 403);
    }

    /**
     * A mapped voucher action is authoritative. The legacy API gates are
     * only a fallback for callers without a granular route mapping.
     */
    private static function authorizeAction($user, string $legacyGate): void
    {
        $ability = \App\Support\Finance\FinanceActionPermission::forRequest(request());
        if ($ability !== null) {
            abort_unless($user->can(
                \App\Support\Finance\FinanceActionPermission::name($ability[0], $ability[1])
            ), 403);
            return;
        }

        abort_unless(Gate::has($legacyGate), 403);
        Gate::authorize($legacyGate);
    }

}
