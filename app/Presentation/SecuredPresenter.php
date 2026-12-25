<?php

declare(strict_types=1);

namespace App\Presentation;

use App\Model\UserFacade;
use Nette\Application\UI\Presenter;

abstract class SecuredPresenter extends Presenter
{
    protected UserFacade $userFacade;

    public function injectUserFacade(UserFacade $userFacade): void
    {
        $this->userFacade = $userFacade;
    }

    protected function startup(): void
    {
        parent::startup();

        if (!$this->getUser()->isLoggedIn()) {
            $this->redirect('Sign:in');
        }

        $userId = (int) $this->getUser()->getId();
        $account = $this->userFacade->getAccessState($userId);

        if (!$account || $account->status !== 'approved') {
            $this->getUser()->logout(true);
            $this->flashMessage('Akun Anda tidak aktif. Silakan hubungi super admin.', 'error');
            $this->redirect('Sign:in');
        }

        $isProfilePage = $this->getName() === 'Admin' && $this->getAction() === 'profile';

        if (!$this->userFacade->isProfileComplete($account) && !$isProfilePage) {
            $this->flashMessage('Silakan lengkapi profil Anda terlebih dahulu sebelum mengakses halaman lain.', 'warning');
            $this->redirect(':Admin:profile');
        }
    }
}
