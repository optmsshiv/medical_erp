<?php
/* The caller must fetch the current account row from the tenant database. */
function pharmacistMayApprove(array $row): bool
{
    if (strtolower(trim((string)($row['status'] ?? ''))) !== 'active') return false;
    return MenuGate::roleSlug((string)($row['role'] ?? '')) === 'pharmacist'
        || ((int)($row['is_authorised_pharmacist'] ?? 0) === 1
            && (int)($row['verified'] ?? 0) === 1
            && trim((string)($row['license_no'] ?? '')) !== '');
}
