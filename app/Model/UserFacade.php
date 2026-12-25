<?php

declare(strict_types=1);

namespace App\Model;

use Nette\Database\Explorer;
use Nette\Database\Table\Selection;
use Nette\Database\UniqueConstraintViolationException;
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
}
