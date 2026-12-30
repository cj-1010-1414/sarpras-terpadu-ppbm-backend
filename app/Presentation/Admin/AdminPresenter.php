<?php

declare(strict_types=1);

namespace App\Presentation\Admin;

use App\Model\AvatarStorage;
use App\Model\UserFacade;
use App\Presentation\SecuredPresenter;
use Nette\Application\UI\Form;
use Nette\Database\Table\ActiveRow;

final class AdminPresenter extends SecuredPresenter
{
    private ActiveRow $currentUserRow;

    public function __construct(
        private AvatarStorage $avatarStorage,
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
}
