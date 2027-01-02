<?php

declare(strict_types=1);

namespace App\Presentation\AdminForms;

use App\Model\CommunityServiceReportFacade;
use App\Model\DuplicateReportDateException;
use App\Presentation\SecuredPresenter;
use Nette\Application\UI\Form;
use Nette\Application\UI\Multiplier;
use Nette\Database\Table\ActiveRow;

final class AdminFormsPresenter extends SecuredPresenter
{
    private ?int $editingReportId = null;

    /** @var array<string, mixed>|null */
    private ?array $editingReportData = null;

    /** @var list<object{id: ?int, title: string, description: string, authorId: ?int, authorLabel: string, isOwner: bool, isEditable: bool}>|null */
    private ?array $submittedSpots = null;

    public function __construct(
        private CommunityServiceReportFacade $communityServiceReportFacade,
    ) {
        parent::__construct();
    }

    protected function startup(): void
    {
        parent::startup();
        $this->setLayout('admin');
    }

    private function requireCommunityServiceWriter(): ActiveRow
    {
        $actor = $this->currentAccount
            ?? $this->userFacade->getAccessState((int) $this->getUser()->getId());

        if (!$actor || !$this->communityServiceReportFacade->canWriteReport($actor)) {
            $this->error('Akses ditolak. Anda tidak memiliki izin menulis laporan kerja bakti.', 403);
        }

        return $actor;
    }

    public function actionCommunityServiceReport(?int $id = null): void
    {
        $actor = $this->requireCommunityServiceWriter();

        $this->editingReportId = null;
        $this->editingReportData = null;

        if ($id !== null) {
            $data = $this->communityServiceReportFacade->getReportForForm($id, (int) $actor->id);
            if ($data === null) {
                $this->error('Laporan kerja bakti tidak ditemukan.', 404);
            }

            $this->editingReportId = $id;
            $this->editingReportData = $data;
        }
    }

    public function renderCommunityServiceReport(): void
    {
        $actor = $this->requireCommunityServiceWriter();

        $isEdit = $this->editingReportData !== null;
        $isSuperAdmin = $actor->role === 'super_admin';

        if ($this->submittedSpots !== null) {
            if ($isEdit && !$isSuperAdmin) {
                $locked = array_values(array_filter(
                    $this->editingReportData['spots'],
                    static fn(object $s): bool => !$s->isEditable,
                ));
                $spots = array_merge($locked, $this->submittedSpots);
            } else {
                $spots = $this->submittedSpots;
            }
        } elseif ($isEdit) {
            $spots = $this->editingReportData['spots'];
        } else {
            $spots = [];
        }

        $this->template->isEdit = $isEdit;
        $this->template->reportId = $this->editingReportId;
        $this->template->createdAt = $isEdit ? $this->editingReportData['createdAt'] : null;
        $this->template->updatedAt = $isEdit ? $this->editingReportData['updatedAt'] : null;
        $this->template->canDeleteReport = $isEdit ? $this->editingReportData['canDeleteReport'] : false;
        $this->template->spots = $spots;
        $this->template->existingPhotos = $isEdit ? $this->editingReportData['photos'] : [];
        $this->template->currentWriterName = $actor->full_name ?: ($actor->nickname ?: $actor->phone);
    }

    protected function createComponentCommunityServiceReportForm(): Form
    {
        $actor = $this->requireCommunityServiceWriter();
        $isEdit = $this->editingReportData !== null;

        $form = new Form();

        $form->addText('activity_date', 'Tanggal Kerja Bakti')
            ->setHtmlType('date')
            ->setDefaultValue($isEdit ? $this->editingReportData['activityDate'] : date('Y-m-d'))
            ->setDisabled($isEdit)
            ->setRequired('Mohon pilih tanggal kerja bakti.');

        $form->addSubmit('send', 'Simpan Laporan');

        $form->onSuccess[] = function (Form $f, \stdClass $data) use ($actor): void {
            $this->requireCommunityServiceWriter();

            $httpRequest = $this->getHttpRequest();
            $rawIds = $httpRequest->getPost('spot_ids');
            $rawTitles = $httpRequest->getPost('spot_titles');
            $rawDescriptions = $httpRequest->getPost('spot_descriptions');
            $rawDeletePhotoIds = $httpRequest->getPost('delete_photo_ids');
            $files = $httpRequest->getFiles();
            $uploadedPhotos = isset($files['photos']) && is_array($files['photos']) ? $files['photos'] : [];

            $ids = is_array($rawIds) ? array_values($rawIds) : [];
            $titles = is_array($rawTitles) ? array_values($rawTitles) : [];
            $descriptions = is_array($rawDescriptions) ? array_values($rawDescriptions) : [];

            $rowCount = max(count($titles), count($descriptions));
            $submittedSpots = [];
            $rehydrateSpots = [];

            for ($i = 0; $i < $rowCount; $i++) {
                $rawId = isset($ids[$i]) ? trim((string) $ids[$i]) : '';
                $spotId = ($rawId !== '' && ctype_digit($rawId)) ? (int) $rawId : null;
                $title = isset($titles[$i]) ? (string) $titles[$i] : '';
                $description = isset($descriptions[$i]) ? (string) $descriptions[$i] : '';

                $submittedSpots[] = [
                    'id' => $spotId,
                    'title' => $title,
                    'description' => $description,
                ];

                $rehydrateSpots[] = (object) [
                    'id' => $spotId,
                    'title' => $title,
                    'description' => $description,
                    'authorId' => (int) $actor->id,
                    'authorLabel' => 'Anda',
                    'isOwner' => true,
                    'isEditable' => true,
                ];
            }

            $deletePhotoIds = [];
            if (is_array($rawDeletePhotoIds)) {
                foreach ($rawDeletePhotoIds as $rawPhotoId) {
                    if (is_scalar($rawPhotoId) && ctype_digit((string) $rawPhotoId)) {
                        $deletePhotoIds[] = (int) $rawPhotoId;
                    }
                }
            }

            $activityDate = $this->editingReportData !== null
                ? (string) $this->editingReportData['activityDate']
                : (string) $data->activity_date;

            try {
                $savedId = $this->communityServiceReportFacade->saveReport(
                    $this->editingReportId,
                    $activityDate,
                    $submittedSpots,
                    $deletePhotoIds,
                    $uploadedPhotos,
                    (int) $actor->id,
                );

                $this->flashMessage(
                    $this->editingReportId === null
                        ? 'Laporan kerja bakti berhasil diterbitkan.'
                        : 'Laporan kerja bakti berhasil diperbarui.',
                    'success',
                );
                $this->redirect('communityServiceReport', ['id' => $savedId]);
            } catch (DuplicateReportDateException $e) {
                $this->flashMessage(
                    $e->getMessage() . ' Anda diarahkan ke formulir penyuntingan tanggal tersebut.',
                    'info',
                );
                $this->redirect('communityServiceReport', ['id' => $e->existingReportId]);
            } catch (\InvalidArgumentException | \RuntimeException $e) {
                $this->submittedSpots = $rehydrateSpots;
                $this->flashMessage($e->getMessage(), 'error');
            }
        };

        $form->onError[] = function (Form $f): void {
            foreach ($f->getErrors() as $error) {
                $this->flashMessage($error, 'error');
            }
        };

        return $form;
    }

    /**
     * Keep here if the edit form has a Delete button; place on AdminPresenter too
     * (or move it there) if Delete is triggered from the Admin:communityServiceReport listing.
     */
    protected function createComponentDeleteCommunityServiceReportForm(): Multiplier
    {
        $this->requireCommunityServiceWriter();

        return new Multiplier(function (string $reportId): Form {
            $form = new Form();
            $form->addProtection('Sesi keamanan kedaluwarsa, silakan muat ulang halaman.');

            $form->addSubmit('delete', 'Hapus')->onClick[] = function () use ($reportId): void {
                $actor = $this->requireCommunityServiceWriter();

                if (!ctype_digit($reportId)) {
                    $this->error('ID laporan tidak valid.');
                }

                try {
                    $this->communityServiceReportFacade->deleteReport((int) $reportId, (int) $actor->id);
                    $this->flashMessage('Laporan kerja bakti berhasil dihapus.', 'success');
                    $this->redirect('Admin:communityServiceReport');
                } catch (\RuntimeException $e) {
                    $this->flashMessage($e->getMessage(), 'error');
                    $this->redirect('this');
                }
            };

            return $form;
        });
    }
}
