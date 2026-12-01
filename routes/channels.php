<?php

use App\Models\Table;
use Illuminate\Support\Facades\Broadcast;

$allowedStaffRoles = ['admin', 'supervisor', 'cashier', 'caixa', 'waiter', 'garcom'];

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

Broadcast::channel('orders', function ($user) use ($allowedStaffRoles) {
    return $user !== null
        && empty($user->saas_tenant_id)
        && in_array(strtolower(trim((string) $user->role)), $allowedStaffRoles, true);
});

Broadcast::channel('orders.{tenantId}', function ($user, $tenantId) use ($allowedStaffRoles) {
    if ($user === null || ! in_array(strtolower(trim((string) $user->role)), $allowedStaffRoles, true)) {
        return false;
    }

    if ((bool) ($user->is_super_admin ?? false)) {
        return true;
    }

    return (string) $user->saas_tenant_id === (string) $tenantId;
});

Broadcast::channel('tables.{tableId}', function ($user, $tableId) use ($allowedStaffRoles) {
    if ($user === null || ! in_array(strtolower(trim((string) $user->role)), $allowedStaffRoles, true)) {
        return false;
    }

    if ((bool) ($user->is_super_admin ?? false)) {
        return true;
    }

    $table = Table::withoutGlobalScopes()->find($tableId);
    if (! $table) {
        return false;
    }

    return $table->saas_tenant_id === null || (string) $table->saas_tenant_id === (string) $user->saas_tenant_id;
});
