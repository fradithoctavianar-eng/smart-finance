<?php

namespace App\Policies;

use App\Models\CsvHistory;
use App\Models\User;

class CsvHistoryPolicy
{
    /**
     * Strict multi-tenant isolation: hanya pemilik user_id yang diizinkan mengakses history.
     */
    public function view(User $user, CsvHistory $csvHistory): bool
    {
        return (int) $user->id === (int) $csvHistory->user_id;
    }

    public function update(User $user, CsvHistory $csvHistory): bool
    {
        return (int) $user->id === (int) $csvHistory->user_id;
    }

    public function delete(User $user, CsvHistory $csvHistory): bool
    {
        return (int) $user->id === (int) $csvHistory->user_id;
    }

    public function addTransaction(User $user, CsvHistory $csvHistory): bool
    {
        return (int) $user->id === (int) $csvHistory->user_id;
    }
}
