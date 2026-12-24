<?php

declare(strict_types=1);

namespace App\Presentation\UserApproval;

use App\Model\UserFacade;
use Nette\Application\UI\Form;
use Nette\Application\UI\Multiplier;
use Nette\Application\UI\Presenter;

final class UserApprovalPresenter extends Presenter
{
  public function __construct(private UserFacade $userFacade)
  {
    parent::__construct();
  }

  protected function startup(): void
  {
    parent::startup();

    if (!$this->getUser()->isLoggedIn()) {
      $this->redirect("Sign:in");
    }

    if (!$this->getUser()->isInRole("super_admin")) {
      $this->error("Access denied. Super admin only.", 403);
    }
  }

  public function renderDefault(): void
  {
    $this->template->pendingUsers = $this->userFacade->getPendingUsers();
  }

  protected function createComponentActionForm(): Multiplier
  {
    return new Multiplier(function (string $userId): Form {
      $form = new Form();
      $form->addProtection(
        "Your session expired. Please refresh and try again.",
      );

      $form->onError[] = function (Form $f): void {
        foreach ($f->getErrors() as $error) {
          $this->flashMessage($error, "error");
        }
      };

      $form->addSubmit("approve", "Approve")->onClick[] = function () use (
        $userId,
      ): void {
        if (!ctype_digit($userId)) {
          $this->error("Invalid user ID.");
        }

        $ok = $this->userFacade->approveUser(
          (int) $userId,
          (int) $this->getUser()->getId(),
        );
        $this->flashMessage(
          $ok ? "User approved." : "User is no longer pending.",
          $ok ? "success" : "warning",
        );
        $this->redirect("this");
      };

      $form->addSubmit("reject", "Reject")->onClick[] = function () use (
        $userId,
      ): void {
        if (!ctype_digit($userId)) {
          $this->error("Invalid user ID.");
        }

        $ok = $this->userFacade->rejectUser(
          (int) $userId,
          (int) $this->getUser()->getId(),
        );
        $this->flashMessage(
          $ok ? "User rejected." : "User is no longer pending.",
          $ok ? "info" : "warning",
        );
        $this->redirect("this");
      };

      return $form;
    });
  }
}
