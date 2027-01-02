<?php

declare(strict_types=1);

namespace App\Model;

use Nette\Database\Explorer;
use Nette\Database\Table\Selection;
use Nette\Database\UniqueConstraintViolationException;
use Nette\Database\Table\ActiveRow;
use Nette\Security\AuthenticationException;
use Nette\Security\Authenticator;
use Nette\Security\IIdentity;
use Nette\Security\Passwords;
use Nette\Security\SimpleIdentity;

final class UserFacade implements Authenticator
{
    public function __construct(
        private Explorer $database,
        private Passwords $passwords,
    ) {}

    /**
     * Normalizes 08..., 628..., or +628... (with spaces/dashes) into +628...
     */
    public function normalizeIndonesianPhone(string $rawPhone): string
    {
        $digits = preg_replace("/\D+/", "", $rawPhone) ?? "";

        if (str_starts_with($digits, "0")) {
            $digits = "62" . substr($digits, 1);
        } elseif (str_starts_with($digits, "8")) {
            $digits = "62" . $digits;
        }

        // Indonesian mobile numbers: 62 + 8 + [1-9] + 6..11 more digits (10-15 digits as 08...)
        if (!preg_match('/^628[1-9][0-9]{6,11}$/', $digits)) {
            throw new \InvalidArgumentException(
                "Please enter a valid Indonesian mobile number.",
            );
        }

        return "+" . $digits;
    }

    public function register(string $rawPhone, string $password): void
    {
        $phone = $this->normalizeIndonesianPhone($rawPhone);

        try {
            $this->database->table("users")->insert([
                "phone" => $phone,
                "password_hash" => $this->passwords->hash($password),
                "role" => "user",
                "status" => "pending",
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new DuplicatePhoneException(
                "This phone number is already registered.",
            );
        }
    }

    public function authenticate(string $user, string $password): IIdentity
    {
        try {
            $phone = $this->normalizeIndonesianPhone($user);
        } catch (\InvalidArgumentException) {
            throw new AuthenticationException(
                "Invalid phone number or password.",
                self::IdentityNotFound,
            );
        }

        $row = $this->database->table("users")->where("phone", $phone)->fetch();

        if (!$row || !$this->passwords->verify($password, $row->password_hash)) {
            throw new AuthenticationException(
                "Invalid phone number or password.",
                self::InvalidCredential,
            );
        }

        if ($row->status === "pending") {
            throw new AuthenticationException(
                "Your account is still waiting for super admin approval.",
                self::NotApproved,
            );
        }

        if ($row->status !== "approved") {
            throw new AuthenticationException(
                "Your account is not active. Please contact the administrator.",
                self::NotApproved,
            );
        }

        if ($this->passwords->needsRehash($row->password_hash)) {
            $row->update([
                "password_hash" => $this->passwords->hash($password),
            ]);
        }

        return new SimpleIdentity($row->id, [$row->role], ["phone" => $row->phone]);
    }

    public function getPendingUsers(): Selection
    {
        return $this->database
            ->table("users")
            ->where("status", "pending")
            ->order("created_at ASC");
    }

    public function approveUser(int $userId, int $adminId): bool
    {
        $updated = $this->database
            ->table("users")
            ->where("id", $userId)
            ->where("status", "pending")
            ->update([
                "status" => "approved",
                "approved_by" => $adminId,
                "approved_at" => new \DateTimeImmutable(),
            ]);

        return $updated > 0;
    }

    public function rejectUser(int $userId, int $adminId): bool
    {
        $updated = $this->database
            ->table("users")
            ->where("id", $userId)
            ->where("status", "pending")
            ->update([
                "status" => "rejected",
                "approved_by" => $adminId,
                "approved_at" => new \DateTimeImmutable(),
            ]);

        return $updated > 0;
    }

    public function requestPasswordReset(string $rawPhone): void
    {
        $phone = $this->normalizeIndonesianPhone($rawPhone);

        $user = $this->database->table('users')
            ->where('phone', $phone)
            ->where('status', 'approved')
            ->fetch();

        if (!$user) {
            return;
        }

        $alreadyPending = $this->database->table('password_reset_requests')
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->fetch();

        if ($alreadyPending) {
            return;
        }

        $this->database->table('password_reset_requests')->insert([
            'user_id' => $user->id,
            'status' => 'pending',
        ]);
    }

    public const WAY_OF_ADDRESS_OPTIONS = [
        'Mas' => 'Mas',
        'Cak' => 'Cak',
        'Pak' => 'Pak',
        'Abah' => 'Abah',
        'Mr.' => 'Mr.',
    ];

    public const ROLE_OPTIONS = [
        'user' => 'User',
        'admin' => 'Admin',
        'super_admin' => 'Super Admin',
    ];

    public function getAccessState(int $userId): ?ActiveRow
    {
        return $this->database->table('users')
            ->select('id, phone, avatar_path, nickname, full_name, way_of_address, role, status, profile_completed_at, can_appoint_super_admin')
            ->where('id', $userId)
            ->fetch();
    }

    public function isProfileComplete(ActiveRow $row): bool
    {
        return $row->profile_completed_at !== null
            && !empty($row->avatar_path)
            && trim((string) $row->nickname) !== ''
            && trim((string) $row->full_name) !== '';
    }

    /**
     * Only updates user-editable profile fields.
     * Never touches phone, role, way_of_address, or can_appoint_super_admin.
     */
    public function saveOwnProfile(
        int $userId,
        string $nickname,
        string $fullName,
        ?string $newAvatarPath,
    ): void {
        $row = $this->database->table('users')
            ->where('id', $userId)
            ->fetch();

        if (!$row) {
            throw new \RuntimeException('Akun tidak ditemukan.');
        }

        $finalAvatar = $newAvatarPath ?? $row->avatar_path;
        if (empty($finalAvatar)) {
            throw new \InvalidArgumentException('Foto profil wajib diunggah.');
        }

        $cleanNickname = trim($nickname);
        $cleanFullName = trim($fullName);
        if ($cleanNickname === '' || $cleanFullName === '') {
            throw new \InvalidArgumentException('Nama panggilan dan nama lengkap wajib diisi.');
        }

        $data = [
            'nickname' => $cleanNickname,
            'full_name' => $cleanFullName,
            'avatar_path' => $finalAvatar,
            'profile_completed_at' => $row->profile_completed_at ?? new \DateTimeImmutable(),
        ];

        $row->update($data);
    }

    public function canAppointSuperAdmin(int $userId): bool
    {
        $row = $this->getAccessState($userId);

        return $row !== null
            && $row->status === 'approved'
            && $row->role === 'super_admin'
            && (bool) $row->can_appoint_super_admin;
    }

    public function getApprovedUsers(): Selection
    {
        return $this->database->table('users')
            ->select('id, phone, nickname, full_name, avatar_path, way_of_address, role, status, profile_completed_at, can_appoint_super_admin')
            ->where('status', 'approved')
            ->order('id ASC');
    }

    public function updateWayOfAddress(int $targetUserId, ?string $wayOfAddress, int $actorId): void
    {
        $actor = $this->getAccessState($actorId);
        if (!$actor || $actor->status !== 'approved' || $actor->role !== 'super_admin') {
            throw new \RuntimeException('Hanya super admin yang dapat mengubah sapaan.');
        }

        if ($wayOfAddress !== null && !isset(self::WAY_OF_ADDRESS_OPTIONS[$wayOfAddress])) {
            throw new \InvalidArgumentException('Pilihan sapaan tidak valid.');
        }

        $updated = $this->database->table('users')
            ->where('id', $targetUserId)
            ->update(['way_of_address' => $wayOfAddress]);

        if ($updated === 0) {
            $exists = $this->database->table('users')->where('id', $targetUserId)->fetch();
            if (!$exists) {
                throw new \RuntimeException('User tidak ditemukan.');
            }
        }
    }

    public function updateUserRole(int $targetUserId, string $newRole, int $actorId): void
    {
        if (!isset(self::ROLE_OPTIONS[$newRole])) {
            throw new \InvalidArgumentException('Role tidak valid.');
        }

        if ($targetUserId === $actorId) {
            throw new \RuntimeException('Anda tidak dapat mengubah role akun Anda sendiri.');
        }

        $this->database->transaction(function () use ($targetUserId, $newRole, $actorId): void {
            $actor = $this->database->query(
                'SELECT id, role, status, can_appoint_super_admin FROM users WHERE id = ? FOR UPDATE',
                $actorId,
            )->fetch();

            $target = $this->database->query(
                'SELECT id, role, status, can_appoint_super_admin FROM users WHERE id = ? FOR UPDATE',
                $targetUserId,
            )->fetch();

            if (!$actor || $actor->status !== 'approved' || $actor->role !== 'super_admin') {
                throw new \RuntimeException('Hanya super admin yang dapat mengubah role.');
            }

            if (!$target || $target->status !== 'approved') {
                throw new \RuntimeException('Target user tidak aktif atau tidak ditemukan.');
            }

            if ((bool) $target->can_appoint_super_admin) {
                throw new \RuntimeException('Role super admin utama tidak dapat diubah dari halaman ini.');
            }

            $actorIsRoot = (bool) $actor->can_appoint_super_admin;

            if ($newRole === 'super_admin' && !$actorIsRoot) {
                throw new \RuntimeException('Hanya dua super admin utama yang dapat mengangkat super admin baru.');
            }

            if ($target->role === 'super_admin' && !$actorIsRoot) {
                throw new \RuntimeException('Hanya dua super admin utama yang dapat mengubah role sesama super admin.');
            }

            $this->database->table('users')
                ->where('id', $targetUserId)
                ->update(['role' => $newRole]);
        });
    }

    public function deleteUser(int $targetId, int $actorId): ?string
    {
        $actor = $this->getAccessState($actorId);
        if (!$actor || $actor->role !== 'super_admin') {
            throw new \RuntimeException('Akses ditolak. Khusus super admin.');
        }

        $target = $this->getAccessState($targetId);
        if (!$target) {
            throw new \RuntimeException('Akun tidak ditemukan.');
        }

        if ((int) $target->id === (int) $actor->id) {
            throw new \RuntimeException('Anda tidak dapat menghapus akun sendiri.');
        }

        if ((bool) $target->can_appoint_super_admin) {
            throw new \RuntimeException('Akun super admin utama tidak dapat dihapus.');
        }

        if (!(bool) $actor->can_appoint_super_admin && $target->role === 'super_admin') {
            throw new \RuntimeException('Hanya super admin utama yang dapat menghapus super admin lain.');
        }

        $avatarPath = $target->avatar_path;

        try {
            $target->delete();
        } catch (\Nette\Database\ForeignKeyConstraintViolationException) {
            throw new \RuntimeException(
                'Akun tidak dapat dihapus karena masih terhubung dengan data lain.'
            );
        }

        return $avatarPath;
    }

    public const PERM_COMMUNITY_SERVICE_WRITE = 'community_service_report.write';

    public const PERMISSION_OPTIONS = [
        self::PERM_COMMUNITY_SERVICE_WRITE => 'Tulis Laporan Kerja Bakti',
        // Register future module permissions here
    ];

    /** @var array<int, list<string>> */
    private array $permissionCache = [];

    /**
     * Checks whether an account can perform a specific action.
     * super_admin always passes; regular admins need an explicit row in user_permissions.
     */
    public function hasPermission(ActiveRow $actor, string $permission): bool
    {
        if ($actor->status !== 'approved') {
            return false;
        }

        if ($actor->role === 'super_admin') {
            return true;
        }

        if ($actor->role !== 'admin') {
            return false;
        }

        if (!array_key_exists($permission, self::PERMISSION_OPTIONS)) {
            return false;
        }

        return in_array($permission, $this->getUserPermissions((int) $actor->id), true);
    }

    /**
     * Returns explicit permission keys granted to a user (cached per request).
     *
     * @return list<string>
     */
    public function getUserPermissions(int $userId): array
    {
        if (isset($this->permissionCache[$userId])) {
            return $this->permissionCache[$userId];
        }

        /** @var list<string> $rows */
        $rows = array_values(
            $this->database->table('user_permissions')
                ->select('permission')
                ->where('user_id', $userId)
                ->order('permission ASC')
                ->fetchPairs(null, 'permission'),
        );

        $this->permissionCache[$userId] = $rows;
        return $rows;
    }

    /**
     * Replaces an admin's granted permissions (super_admin only).
     * Diffs against existing rows so granted_by/granted_at stay intact for unchanged grants.
     *
     * @param list<string> $permissions
     */
    public function setUserPermissions(int $targetUserId, array $permissions, int $actorId): void
    {
        $actor = $this->getAccessState($actorId);
        if (!$actor || $actor->status !== 'approved' || $actor->role !== 'super_admin') {
            throw new \RuntimeException('Akses ditolak. Khusus super admin.');
        }

        $target = $this->getAccessState($targetUserId);
        if (!$target || $target->status !== 'approved') {
            throw new \RuntimeException('Akun pengurus tidak ditemukan atau belum disetujui.');
        }

        if ($target->role !== 'admin') {
            throw new \RuntimeException('Hak akses granular hanya berlaku untuk akun dengan role admin.');
        }

        $desired = [];
        foreach ($permissions as $perm) {
            if (!array_key_exists($perm, self::PERMISSION_OPTIONS)) {
                throw new \InvalidArgumentException("Hak akses tidak dikenali: {$perm}");
            }
            $desired[] = $perm;
        }
        $desired = array_values(array_unique($desired));

        $current = $this->getUserPermissions($targetUserId);
        $toDelete = array_values(array_diff($current, $desired));
        $toInsert = array_values(array_diff($desired, $current));

        $this->database->beginTransaction();
        try {
            if ($toDelete !== []) {
                $this->database->table('user_permissions')
                    ->where('user_id', $targetUserId)
                    ->where('permission', $toDelete)
                    ->delete();
            }

            foreach ($toInsert as $perm) {
                $this->database->table('user_permissions')->insert([
                    'user_id' => $targetUserId,
                    'permission' => $perm,
                    'granted_by' => $actorId,
                ]);
            }

            $this->database->commit();
        } catch (\Throwable $e) {
            if ($this->database->getConnection()->getPdo()->inTransaction()) {
                $this->database->rollBack();
            }
            throw $e;
        }

        unset($this->permissionCache[$targetUserId]);
    }
}
