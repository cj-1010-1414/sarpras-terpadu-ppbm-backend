<?php

declare(strict_types=1);

namespace App\Presentation\AdminForms;

use App\Presentation\SecuredPresenter;

final class AdminFormsPresenter extends SecuredPresenter
{
    protected function startup(): void
    {
        parent::startup();
        $this->setLayout('admin');
    }
}
