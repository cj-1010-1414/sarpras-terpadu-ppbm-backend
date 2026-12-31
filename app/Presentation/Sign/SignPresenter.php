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
    // Prefix (+62, 62, or 0) is now optional; users can enter 812... directly next to the +62 badge.
    // Escaped \- works in both HTML5 v-flag regex and PHP PCRE.
    private const ID_PHONE_PATTERN = "((?:\+62|62|0)[ \-]*)?8[1-9][0-9 \-]{6,14}";

    public function __construct(private UserFacade $userFacade)
    {
        parent::__construct();
    }

    protected function startup(): void
    {
        parent::startup();
        $this->setLayout("auth");
    }

    public function actionIn(): void
    {
        if ($this->getUser()->isLoggedIn()) {
            $this->redirect("Front:");
        }
    }

    public function actionUp(): void
    {
        if ($this->getUser()->isLoggedIn()) {
            $this->redirect("Front:");
        }
    }

    public function actionOut(): void
    {
        $this->getUser()->logout(true);
        $this->flashMessage("You have been signed out.", "info");
        $this->redirect("in");
    }

    public function actionForgotPassword(): void
    {
        if ($this->getUser()->isLoggedIn()) {
            $this->redirect('Front:');
        }
    }

    protected function createComponentSignUpForm(): Form
    {
        $form = new Form();

        $form
            ->addText("phone", "Phone number (Indonesia):")
            ->setHtmlType("tel")
            ->setHtmlAttribute("placeholder", "81234567890")
            ->setRequired("Mohon masukan nomer HP.")
            ->addRule(
                $form::Pattern,
                "Masukkan nomor HP Indonesia yang valid (contoh: 81234567890).",
                self::ID_PHONE_PATTERN,
            );

        $form
            ->addPassword("password", "Password:")
            ->setRequired("Mohon masukan password.")
            ->addRule(
                $form::MinLength,
                "Password must be at least %d characters.",
                8,
            );

        $form
            ->addPassword("passwordConfirm", "Confirm password:")
            ->setRequired("Mohon masukan password ulangan.")
            ->addRule($form::Equal, "Password ulangan tidak sama.", $form["password"])
            ->setOmitted();

        $form->addSubmit("send", "Register");
        $form->onSuccess[] = $this->signUpFormSucceeded(...);

        return $form;
    }

    private function signUpFormSucceeded(Form $form, \stdClass $data): void
    {
        try {
            $phone = $this->normalizePhoneInput($data->phone);
            $this->userFacade->register($phone, $data->password);
            $this->flashMessage(
                "Pendaftaran berhasil. Mohon menunggu admin untuk menyetujui pendaftaran anda sebelum bisa masuk.",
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
            ->setHtmlAttribute("placeholder", "81234567890")
            ->setRequired("Mohon masukan nomer HP.");

        $form
            ->addPassword("password", "Password:")
            ->setRequired("Mohon masukan password.");

        $form->addCheckbox("remember", "Keep me signed in");
        $form->addSubmit("send", "Sign in");
        $form->onSuccess[] = $this->signInFormSucceeded(...);

        return $form;
    }

    private function signInFormSucceeded(Form $form, \stdClass $data): void
    {
        try {
            $phone = $this->normalizePhoneInput($data->phone);
            $this->getUser()->setExpiration($data->remember ? "14 days" : "2 hours");
            $this->getUser()->login($phone, $data->password);
            $this->redirect("Admin:");
        } catch (AuthenticationException $e) {
            $form->addError($e->getMessage());
        }
    }

    protected function createComponentForgotPasswordForm(): Form
    {
        $form = new Form;

        $form->addText('phone', 'Nomor HP:')
            ->setHtmlType('tel')
            ->setHtmlAttribute('placeholder', '81234567890')
            ->setRequired('Mohon masukkan nomor HP Anda.')
            ->addRule(
                $form::Pattern,
                'Masukkan nomor HP Indonesia yang valid (contoh: 81234567890).',
                self::ID_PHONE_PATTERN,
            );

        $form->addSubmit('send', 'Kirim Permintaan');
        $form->onSuccess[] = $this->forgotPasswordFormSucceeded(...);

        return $form;
    }

    private function forgotPasswordFormSucceeded(Form $form, \stdClass $data): void
    {
        try {
            $phone = $this->normalizePhoneInput($data->phone);
            $this->userFacade->requestPasswordReset($phone);
            $this->flashMessage(
                'Jika nomor HP tersebut terdaftar dan aktif, permintaan reset password telah dikirim ke super admin.',
                'success',
            );
            $this->redirect('in');
        } catch (\InvalidArgumentException $e) {
            $form->addError($e->getMessage());
        }
    }

    /**
     * Converts 812..., 0812..., 62812..., or +62812... into canonical +62812... before passing to UserFacade.
     */
    private function normalizePhoneInput(string $phone): string
    {
        $clean = preg_replace('/[ \-]+/', '', trim($phone)) ?? '';

        if (str_starts_with($clean, '+62')) {
            return $clean;
        }
        if (str_starts_with($clean, '62')) {
            return '+' . $clean;
        }
        if (str_starts_with($clean, '0')) {
            return '+62' . substr($clean, 1);
        }
        if (str_starts_with($clean, '8')) {
            return '+62' . $clean;
        }

        // Leave unrecognized formats untouched so UserFacade rejects them normally
        return $phone;
    }
}
