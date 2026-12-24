<?php

declare(strict_types=1);

namespace App\Presentation\Sign;

use App\Model\DuplicatePhoneException;
use App\Model\UserFacade;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Security\AuthenticationException;

final class SignPresenter extends Presenter
{
  // Allows spaces/dashes in 08..., 628..., or +628... (escaped \- works in HTML5 v-flag & PHP)
  private const ID_PHONE_PATTERN = "(\+62|62|0)[ \-]*8[1-9][0-9 \-]{6,14}";

  public function __construct(private UserFacade $userFacade)
  {
    parent::__construct();
  }

  public function actionIn(): void
  {
    if ($this->getUser()->isLoggedIn()) {
      $this->redirect("Home:");
    }
  }

  public function actionUp(): void
  {
    if ($this->getUser()->isLoggedIn()) {
      $this->redirect("Home:");
    }
  }

  public function actionOut(): void
  {
    $this->getUser()->logout(true);
    $this->flashMessage("You have been signed out.", "info");
    $this->redirect("in");
  }

  protected function createComponentSignUpForm(): Form
  {
    $form = new Form();

    $form
      ->addText("phone", "Phone number (Indonesia):")
      ->setHtmlType("tel")
      ->setHtmlAttribute("placeholder", "081234567890 or +6281234567890")
      ->setRequired("Please enter your phone number.")
      ->addRule(
        $form::Pattern,
        "Enter a valid Indonesian mobile number (e.g. 0812... or +62812...).",
        self::ID_PHONE_PATTERN,
      );

    $form
      ->addPassword("password", "Password:")
      ->setRequired("Please enter a password.")
      ->addRule(
        $form::MinLength,
        "Password must be at least %d characters.",
        8,
      );

    $form
      ->addPassword("passwordConfirm", "Confirm password:")
      ->setRequired("Please confirm your password.")
      ->addRule($form::Equal, "Passwords do not match.", $form["password"])
      ->setOmitted();

    $form->addSubmit("send", "Register");
    $form->onSuccess[] = $this->signUpFormSucceeded(...);

    return $form;
  }

  private function signUpFormSucceeded(Form $form, \stdClass $data): void
  {
    try {
      $this->userFacade->register($data->phone, $data->password);
      $this->flashMessage(
        "Registration submitted. Please wait for a super admin to approve your account before signing in.",
        "success",
      );
      $this->redirect("in");
    } catch (DuplicatePhoneException | \InvalidArgumentException $e) {
      $form->addError($e->getMessage());
    }
  }

  protected function createComponentSignInForm(): Form
  {
    $form = new Form();

    $form
      ->addText("phone", "Phone number (Indonesia):")
      ->setHtmlType("tel")
      ->setHtmlAttribute("placeholder", "081234567890 or +6281234567890")
      ->setRequired("Please enter your phone number.");

    $form
      ->addPassword("password", "Password:")
      ->setRequired("Please enter your password.");

    $form->addCheckbox("remember", "Keep me signed in");
    $form->addSubmit("send", "Sign in");
    $form->onSuccess[] = $this->signInFormSucceeded(...);

    return $form;
  }

  private function signInFormSucceeded(Form $form, \stdClass $data): void
  {
    try {
      $this->getUser()->setExpiration($data->remember ? "14 days" : "2 hours");
      $this->getUser()->login($data->phone, $data->password);
      $this->redirect("Home:");
    } catch (AuthenticationException $e) {
      $form->addError($e->getMessage());
    }
  }
}
