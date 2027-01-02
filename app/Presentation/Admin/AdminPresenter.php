<?php

declare(strict_types=1);

namespace App\Presentation\Admin;

use App\Model\AvatarStorage;
use App\Model\UserFacade;
use App\Model\CommunityServiceReportFacade;
use App\Presentation\SecuredPresenter;
use Nette\Application\UI\Form;
use Nette\Application\UI\Multiplier;
use Nette\Database\Table\ActiveRow;

final class AdminPresenter extends SecuredPresenter
{
    private ActiveRow $currentUserRow;

    private const CSR_ADMIN_PER_PAGE = 2;

    public function __construct(
        private AvatarStorage $avatarStorage,
        private CommunityServiceReportFacade $communityServiceReportFacade,
    ) {
        parent::__construct();
    }

    protected function startup(): void
    {
        parent::startup();
        $this->setLayout('admin');
    }

    public function actionProfile(): void
    {
        $row = $this->userFacade->getAccessState((int) $this->getUser()->getId());
        if (!$row) {
            $this->getUser()->logout(true);
            $this->redirect('Sign:in');
        }

        $this->currentUserRow = $row;
    }

    public function renderProfile(): void
    {
        $this->template->userRow = $this->currentUserRow;
        $this->template->isComplete = $this->userFacade->isProfileComplete($this->currentUserRow);
    }

    protected function createComponentProfileForm(): Form
    {
        $form = new Form;
        $hasExistingAvatar = !empty($this->currentUserRow->avatar_path);

        // Do NOT set Form::MaxFileSize to 200 KB here — otherwise large photos
        // are rejected before PHP gets the chance to resize them.
        $avatar = $form->addUpload('avatar', 'Foto Profil:')
            ->setHtmlAttribute('accept', 'image/jpeg,image/png,image/webp')
            ->addRule($form::Image, 'File harus berupa gambar (JPG, PNG, atau WebP).')
            ->addRule(
                $form::MaxFileSize,
                'Ukuran foto maksimal 2 MB sebelum diproses server.',
                AvatarStorage::MAX_RAW_UPLOAD_BYTES,
            );

        if (!$hasExistingAvatar) {
            $avatar->setRequired('Foto profil wajib diunggah.');
        }

        $form->addText('phone', 'Nomor HP:')
            ->setDisabled()
            ->setDefaultValue($this->currentUserRow->phone);

        $form->addSelect('way_of_address', 'Sapaan:', UserFacade::WAY_OF_ADDRESS_OPTIONS)
            ->setPrompt('Belum ditentukan oleh super admin')
            ->setDisabled()
            ->setDefaultValue($this->currentUserRow->way_of_address);

        $form->addText('nickname', 'Nama Panggilan:')
            ->setRequired('Nama panggilan wajib diisi.')
            ->addRule($form::MaxLength, 'Maksimal %d karakter.', 50)
            ->setDefaultValue($this->currentUserRow->nickname ?? '');

        $form->addText('full_name', 'Nama Lengkap:')
            ->setRequired('Nama lengkap wajib diisi.')
            ->addRule($form::MaxLength, 'Maksimal %d karakter.', 120)
            ->setDefaultValue($this->currentUserRow->full_name ?? '');

        $form->addSubmit('send', 'Simpan Profil');
        $form->onSuccess[] = $this->profileFormSucceeded(...);

        return $form;
    }

    private function profileFormSucceeded(Form $form, \stdClass $data): void
    {
        $wasComplete = $this->userFacade->isProfileComplete($this->currentUserRow);
        $oldAvatarPath = $this->currentUserRow->avatar_path;
        $newAvatarPath = null;

        try {
            if ($data->avatar->hasFile()) {
                $newAvatarPath = $this->avatarStorage->save($data->avatar);
            }

            $this->userFacade->saveOwnProfile(
                (int) $this->currentUserRow->id,
                $data->nickname,
                $data->full_name,
                $newAvatarPath,
            );

            // Delete old file only AFTER the database update succeeds
            if ($newAvatarPath !== null && $oldAvatarPath !== null) {
                $this->avatarStorage->delete($oldAvatarPath);
            }
        } catch (\RuntimeException | \InvalidArgumentException $e) {
            if ($newAvatarPath !== null) {
                $this->avatarStorage->delete($newAvatarPath);
            }

            $this->flashMessage($e->getMessage(), 'error');
            $this->redirect('this');
        }

        if (!$wasComplete) {
            $this->flashMessage('Profil berhasil dilengkapi. Anda sekarang dapat mengakses halaman lain.', 'success');
            $this->redirect('default');
        }

        $this->flashMessage('Profil berhasil diperbarui.', 'success');
        $this->redirect('this');
    }

    /**
     * Checks live DB role instead of the login session snapshot.
     * Reuses $this->currentAccount from SecuredPresenter::startup() to avoid duplicate queries.
     */
    private function requireSuperAdmin(): ActiveRow
    {
        $actor = $this->currentAccount
            ?? $this->userFacade->getAccessState((int) $this->getUser()->getId());

        if (!$actor || $actor->role !== 'super_admin') {
            $this->error('Akses ditolak. Khusus super admin.', 403);
        }

        return $actor;
    }

    // -------------------------------------------------------------------------
    // User Management
    // -------------------------------------------------------------------------

    protected function createComponentActionForm(): Multiplier
    {
        // Guard here too so a non-super-admin cannot trigger ?do=actionForm-... from another Admin action
        $this->requireSuperAdmin();

        return new Multiplier(function (string $userId): Form {
            $form = new Form();

            $form->onError[] = function (Form $f): void {
                foreach ($f->getErrors() as $error) {
                    $this->flashMessage($error, 'error');
                }
            };

            $form->addSubmit('approve', 'Approve')->onClick[] = function () use (
                $userId,
            ): void {
                $this->requireSuperAdmin();

                if (!ctype_digit($userId)) {
                    $this->error('Invalid user ID.');
                }

                $ok = $this->userFacade->approveUser(
                    (int) $userId,
                    (int) $this->getUser()->getId(),
                );
                $this->flashMessage(
                    $ok ? 'Pendaftar diterima.' : 'User is no longer pending.',
                    $ok ? 'success' : 'warning',
                );
                $this->redirect('this');
            };

            $form->addSubmit('reject', 'Reject')->onClick[] = function () use (
                $userId,
            ): void {
                $this->requireSuperAdmin();

                if (!ctype_digit($userId)) {
                    $this->error('Invalid user ID.');
                }

                $ok = $this->userFacade->rejectUser(
                    (int) $userId,
                    (int) $this->getUser()->getId(),
                );
                $this->flashMessage(
                    $ok ? 'Pendaftar ditolak.' : 'User is no longer pending.',
                    $ok ? 'info' : 'warning',
                );
                $this->redirect('this');
            };

            return $form;
        });
    }

    public function actionUserManagement(): void
    {
        $this->requireSuperAdmin();
    }

    public function renderUserManagement(): void
    {
        $actor = $this->requireSuperAdmin();

        $this->template->pendingUsers = $this->userFacade->getPendingUsers();
        $this->template->users = $this->userFacade->getApprovedUsers();
        $this->template->actorIsRoot = (bool) $actor->can_appoint_super_admin;
        $this->template->actorId = (int) $this->getUser()->getId();
    }

    protected function createComponentManageUserForm(): Multiplier
    {
        $actor = $this->requireSuperAdmin();
        $actorIsRoot = (bool) $actor->can_appoint_super_admin;

        return new Multiplier(function (string $userId) use ($actorIsRoot): Form {
            $form = new Form();

            if (!ctype_digit($userId)) {
                return $form;
            }

            $target = $this->userFacade->getAccessState((int) $userId);
            if (!$target) {
                return $form;
            }

            $form->addSelect('way_of_address', 'Sapaan', UserFacade::WAY_OF_ADDRESS_OPTIONS)
                ->setPrompt('—')
                ->setDefaultValue($target->way_of_address);

            $canEditRole = $target->id !== (int) $this->getUser()->getId()
                && !(bool) $target->can_appoint_super_admin
                && ($actorIsRoot || $target->role !== 'super_admin');

            if ($canEditRole) {
                $roleChoices = $actorIsRoot
                    ? UserFacade::ROLE_OPTIONS
                    : array_filter(
                        UserFacade::ROLE_OPTIONS,
                        fn(string $key): bool => $key !== 'super_admin',
                        ARRAY_FILTER_USE_KEY,
                    );

                $form->addSelect('role', 'Role', $roleChoices)
                    ->setDefaultValue($target->role);
            }

            $form->addSubmit('save', 'Simpan');

            $form->onSuccess[] = function (Form $f, \stdClass $data) use ($target, $canEditRole): void {
                $this->requireSuperAdmin();

                try {
                    $actorId = (int) $this->getUser()->getId();
                    $this->userFacade->updateWayOfAddress((int) $target->id, $data->way_of_address, $actorId);

                    if ($canEditRole && isset($data->role)) {
                        $this->userFacade->updateUserRole((int) $target->id, $data->role, $actorId);
                    }

                    $this->flashMessage('Data akun berhasil diperbarui.', 'success');
                } catch (\RuntimeException | \InvalidArgumentException $e) {
                    $this->flashMessage($e->getMessage(), 'error');
                }

                $this->redirect('this');
            };

            return $form;
        });
    }

    protected function createComponentDeleteUserForm(): Multiplier
    {
        $this->requireSuperAdmin();

        return new Multiplier(function (string $userId): Form {
            $form = new Form();

            $form->addSubmit('delete', 'Hapus')->onClick[] = function () use ($userId): void {
                $this->requireSuperAdmin();

                if (!ctype_digit($userId)) {
                    $this->error('ID pengguna tidak valid.');
                }

                try {
                    $avatarPath = $this->userFacade->deleteUser(
                        (int) $userId,
                        (int) $this->getUser()->getId(),
                    );

                    // Clean up the deleted user's uploaded avatar file (adjust path if your folder differs)
                    if ($avatarPath) {
                        $avatarsDir = realpath(__DIR__ . '/../../../www/uploads/avatars');
                        $filePath = realpath(__DIR__ . '/../../../www/' . ltrim($avatarPath, '/'));
                        if (
                            $avatarsDir
                            && $filePath
                            && str_starts_with($filePath, $avatarsDir . DIRECTORY_SEPARATOR)
                            && is_file($filePath)
                        ) {
                            @unlink($filePath);
                        }
                    }

                    $this->flashMessage('Akun berhasil dihapus.', 'success');
                } catch (\RuntimeException $e) {
                    $this->flashMessage($e->getMessage(), 'error');
                }

                $this->redirect('this');
            };

            return $form;
        });
    }

    private function requireAdminAccount(): ActiveRow
    {
        $actor = $this->currentAccount
            ?? $this->userFacade->getAccessState((int) $this->getUser()->getId());

        if (!$actor || $actor->status !== 'approved' || !in_array($actor->role, ['admin', 'super_admin'], true)) {
            $this->error('Akses ditolak.', 403);
        }

        return $actor;
    }

    private function requireCommunityServiceWriter(): ActiveRow
    {
        $actor = $this->requireAdminAccount();
        if (!$this->communityServiceReportFacade->canWriteReport($actor)) {
            $this->error('Akses ditolak. Anda tidak memiliki izin mengelola laporan kerja bakti.', 403);
        }

        return $actor;
    }

    public function renderCommunityServiceReport(int $page = 1, string $q = ''): void
    {
        $actor = $this->requireAdminAccount();
        $isSuperAdmin = $actor->role === 'super_admin';
        $canWrite = $this->communityServiceReportFacade->canWriteReport($actor);
        $query = trim($q);

        $result = $this->communityServiceReportFacade->getReportsPage(
            page: $page,
            perPage: self::CSR_ADMIN_PER_PAGE,
            search: $query,
            sort: 'terbaru',
            actorId: (int) $actor->id,
            isSuperAdmin: $isSuperAdmin,
            canWrite: $canWrite,
            includeAuthors: true,
        );

        $this->template->reports = $result['reports'];
        $this->template->q = $query;
        $this->template->page = $result['page'];
        $this->template->totalReports = $result['totalReports'];
        $this->template->totalPages = $result['totalPages'];
        $this->template->rangeStart = $result['rangeStart'];
        $this->template->rangeEnd = $result['rangeEnd'];
        $this->template->paginationPages = $result['paginationPages'];
        $this->template->canWrite = $canWrite;
    }

    protected function createComponentDeleteCommunityServiceReportForm(): Multiplier
    {
        $this->requireCommunityServiceWriter();

        return new Multiplier(function (string $reportId): Form {
            $form = new Form();

            $form->addSubmit('delete', 'Hapus')->onClick[] = function () use ($reportId): void {
                $actor = $this->requireCommunityServiceWriter();

                if (!ctype_digit($reportId)) {
                    $this->error('ID laporan tidak valid.');
                }

                try {
                    $this->communityServiceReportFacade->deleteReport((int) $reportId, (int) $actor->id);
                    $this->flashMessage('Laporan kerja bakti berhasil dihapus.', 'success');
                } catch (\RuntimeException $e) {
                    $this->flashMessage($e->getMessage(), 'error');
                }

                $this->redirect('this');
            };

            return $form;
        });
    }
}
