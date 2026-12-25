<?php

declare(strict_types=1);

namespace App\Presentation\Admin;

use Nette;


final class AdminPresenter extends Nette\Application\UI\Presenter
{
    protected function startup(): void
    {
        parent::startup();
        $this->setLayout("admin");
    }
}
