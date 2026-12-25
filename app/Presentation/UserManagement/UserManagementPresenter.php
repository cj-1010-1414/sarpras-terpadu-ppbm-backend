<?php

declare(strict_types=1);

namespace App\Presentation\UserManagement;

use App\Model\UserFacade;
use App\Presentation\SecuredPresenter;
use Nette\Application\UI\Form;
use Nette\Application\UI\Multiplier;

final class UserManagementPresenter extends SecuredPresenter
{
    private bool $actorIsRoot = false;

    protected function startup(): void
    {
        parent::startup();

        $actor = $this->userFacade->getAccessState((int) $this->getUser()->getId());
        if (!$actor || $actor->role !== 'super_admin') {
            $this->error('Akses ditolak. Khusus super admin.', 403);
        }

        $this->actorIsRoot = (bool) $actor->can_appoint_super_admin;
        $this->setLayout('admin');
    }

    public function renderDefault(): void
    {
        $this->template->users = $this->userFacade->getApprovedUsers();
        $this->template->actorIsRoot = $this->actorIsRoot;
        $this->template->actorId = (int) $this->getUser()->getId();
    }

    protected function createComponentManageUserForm(): Multiplier
    {
        return new Multiplier(function (string $userId): Form {
            $form = new Form;

            if (!ctype_digit($userId)) {
                return $form;
            }

            $target = $this->userFacade->getAccessState((int) $userId);
            if (!$target) {
                return $form;
            }

            $form->addSelect('way_of_address', 'Sapaan', UserFacade::WAY_OF_ADDRESS_OPTIONS)
                ->setPrompt('— Belum ditentukan —')
                ->setDefaultValue($target->way_of_address);

            $canEditRole = $target->id !== (int) $this->getUser()->getId()
                && !(bool) $target->can_appoint_super_admin
                && ($this->actorIsRoot || $target->role !== 'super_admin');

            if ($canEditRole) {
                $roleChoices = $this->actorIsRoot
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
}
