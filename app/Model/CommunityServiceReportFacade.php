<?php

declare(strict_types=1);

namespace App\Model;

use Nette\Database\Explorer;
use Nette\Database\Table\ActiveRow;
use Nette\Database\UniqueConstraintViolationException;
use Nette\Database\SqlLiteral;
use Nette\Http\FileUpload;

final class CommunityServiceReportFacade
{
    public const MAX_PHOTO_BYTES = 204800; // 200 KB
    private const MAX_TITLE_LENGTH = 150;
    private const MAX_DESCRIPTION_LENGTH = 5000;
    private const UPLOAD_SUBDIR = 'uploads/community-service';

    private const ALLOWED_PHOTO_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private Explorer $database,
        private UserFacade $userFacade,
        private string $wwwDir,
    ) {}

    /**
     * Single permission gate for writing kerja bakti reports.
     * Swap/extend this check once the per-user access management page is ready.
     */
    public function canWriteReport(ActiveRow $actor): bool
    {
        return $this->userFacade->hasPermission(
            $actor,
            UserFacade::PERM_COMMUNITY_SERVICE_WRITE,
        );
    }

    public function requireWriter(int $actorId): ActiveRow
    {
        $actor = $this->userFacade->getAccessState($actorId);
        if (!$actor || !$this->canWriteReport($actor)) {
            throw new \RuntimeException('Akses ditolak. Anda tidak memiliki izin untuk mengelola laporan kerja bakti.');
        }

        return $actor;
    }

    /**
     * Returns structured data for the create/edit form (null if report doesn't exist).
     *
     * @return array{
     *   id: int,
     *   activityDate: string,
     *   canDeleteReport: bool,
     *   spots: list<object{id: int, title: string, description: string, authorId: ?int, authorLabel: string, isOwner: bool, isEditable: bool}>,
     *   photos: list<object{id: int, filePath: string, originalName: string, fileSize: int, canDelete: bool}>,
     * }|null
     */
    public function getReportForForm(int $reportId, int $actorId): ?array
    {
        $actor = $this->requireWriter($actorId);
        $isSuperAdmin = $actor->role === 'super_admin';

        $report = $this->database->table('community_service_reports')->get($reportId);
        if (!$report) {
            return null;
        }

        $spotRows = $this->database->table('community_service_spots')
            ->where('report_id', $reportId)
            ->order('sort_order ASC, id ASC')
            ->fetchAll();

        $photoRows = $this->database->table('community_service_photos')
            ->where('report_id', $reportId)
            ->order('sort_order ASC, id ASC')
            ->fetchAll();

        $authorIds = [];
        foreach ($spotRows as $row) {
            if ($row->author_id !== null) {
                $authorIds[] = (int) $row->author_id;
            }
        }
        $authorLabels = $this->loadAuthorLabels($authorIds);

        $spots = [];
        $allOwnedByActor = true;

        foreach ($spotRows as $row) {
            $authorId = $row->author_id !== null ? (int) $row->author_id : null;
            $isOwner = $authorId === $actorId;
            if (!$isOwner) {
                $allOwnedByActor = false;
            }

            $spots[] = (object) [
                'id' => (int) $row->id,
                'title' => (string) $row->title,
                'description' => (string) $row->description,
                'authorId' => $authorId,
                'authorLabel' => $authorId !== null
                    ? ($authorLabels[$authorId] ?? 'Pengurus tidak dikenal')
                    : 'Akun telah dihapus',
                'isOwner' => $isOwner,
                'isEditable' => $isSuperAdmin || $isOwner,
            ];
        }

        $photos = [];
        $allPhotosOwnedByActor = true;

        foreach ($photoRows as $row) {
            $uploadedBy = $row->uploaded_by !== null ? (int) $row->uploaded_by : null;
            if ($uploadedBy !== $actorId) {
                $allPhotosOwnedByActor = false;
            }

            $photos[] = (object) [
                'id' => (int) $row->id,
                'filePath' => (string) $row->file_path,
                'originalName' => (string) $row->original_name,
                'fileSize' => (int) $row->file_size,
                'canDelete' => $isSuperAdmin || $uploadedBy === $actorId,
            ];
        }

        $formatDateTime = static fn($value): string => $value instanceof \DateTimeInterface
            ? $value->format('Y-m-d H:i:s')
            : (string) $value;

        $canDeleteReport = $isSuperAdmin
            || (
                $allPhotosOwnedByActor
                && (count($spotRows) === 0
                    ? ($report->created_by !== null && (int) $report->created_by === $actorId)
                    : $allOwnedByActor)
            );

        $dateValue = $report->activity_date;
        $activityDate = $dateValue instanceof \DateTimeInterface
            ? $dateValue->format('Y-m-d')
            : (string) $dateValue;

        return [
            'id' => (int) $report->id,
            'activityDate' => $activityDate,
            'createdAt' => $formatDateTime($report->created_at),
            'updatedAt' => $formatDateTime($report->updated_at),
            'canDeleteReport' => $canDeleteReport,
            'spots' => $spots,
            'photos' => $photos,
        ];
    }

    /**
     * Creates or updates a report atomically.
     *
     * @param list<array{id: ?int, title: string, description: string}> $submittedSpots
     * @param list<int> $deletePhotoIds
     * @param list<mixed> $uploadedPhotos
     * @return int Saved report ID
     */
    public function saveReport(
        ?int $reportId,
        string $activityDate,
        array $submittedSpots,
        array $deletePhotoIds,
        array $uploadedPhotos,
        int $actorId,
    ): int {
        $actor = $this->requireWriter($actorId);
        $isSuperAdmin = $actor->role === 'super_admin';

        $date = $reportId === null ? $this->validateDate($activityDate) : '';
        $spots = $this->validateSpots($submittedSpots, $reportId === null);
        $photosToSave = $this->validateUploadedPhotos($uploadedPhotos);

        $writtenFiles = [];
        $filesToUnlinkAfterCommit = [];

        $this->database->beginTransaction();
        try {
            if ($reportId === null) {
                $existing = $this->database->table('community_service_reports')
                    ->where('activity_date', $date)
                    ->fetch();

                if ($existing) {
                    throw new DuplicateReportDateException((int) $existing->id);
                }

                if (count($spots) === 0) {
                    throw new \InvalidArgumentException('Minimal satu titik kerja bakti wajib diisi.');
                }

                try {
                    $report = $this->database->table('community_service_reports')->insert([
                        'activity_date' => $date,
                        'created_by' => $actorId,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    $conflict = $this->database->table('community_service_reports')
                        ->where('activity_date', $date)
                        ->fetch();
                    if ($conflict) {
                        throw new DuplicateReportDateException((int) $conflict->id);
                    }
                    throw new \RuntimeException('Gagal menyimpan tanggal laporan karena konflik data.');
                }

                $reportId = (int) $report->id;

                foreach ($spots as $index => $spot) {
                    $this->database->table('community_service_spots')->insert([
                        'report_id' => $reportId,
                        'author_id' => $actorId,
                        'title' => $spot['title'],
                        'description' => $spot['description'],
                        'sort_order' => $index + 1,
                    ]);
                }
            } else {
                $report = $this->database->table('community_service_reports')->get($reportId);
                if (!$report) {
                    throw new \RuntimeException('Laporan kerja bakti tidak ditemukan.');
                }

                $existingSpotRows = $this->database->table('community_service_spots')
                    ->where('report_id', $reportId)
                    ->order('sort_order ASC, id ASC')
                    ->fetchAll();

                $existingSpotsById = [];
                $editableIds = [];
                $lockedIds = [];
                $maxSpotSort = 0;

                foreach ($existingSpotRows as $row) {
                    $sid = (int) $row->id;
                    $existingSpotsById[$sid] = $row;
                    $maxSpotSort = max($maxSpotSort, (int) $row->sort_order);

                    $isEditable = $isSuperAdmin
                        || ($row->author_id !== null && (int) $row->author_id === $actorId);

                    if ($isEditable) {
                        $editableIds[] = $sid;
                    } else {
                        $lockedIds[] = $sid;
                    }
                }

                // Check date change permission & uniqueness
                $currentDate = $report->activity_date instanceof \DateTimeInterface
                    ? $report->activity_date->format('Y-m-d')
                    : (string) $report->activity_date;

                if (trim($activityDate) !== '' && $this->validateDate($activityDate) !== $currentDate) {
                    throw new \RuntimeException('Tanggal kerja bakti tidak dapat diubah setelah laporan diterbitkan.');
                }

                if ($date !== $currentDate) {
                    $canChangeDate = $isSuperAdmin
                        || (count($existingSpotRows) === 0
                            ? ($report->created_by !== null && (int) $report->created_by === $actorId)
                            : count($lockedIds) === 0);

                    if (!$canChangeDate) {
                        throw new \RuntimeException('Tanggal tidak dapat diubah karena terdapat titik milik pengurus lain.');
                    }

                    $conflict = $this->database->table('community_service_reports')
                        ->where('activity_date', $date)
                        ->where('id != ?', $reportId)
                        ->fetch();

                    if ($conflict) {
                        throw new DuplicateReportDateException(
                            (int) $conflict->id,
                            'Tanggal tersebut sudah digunakan oleh laporan kerja bakti lain.',
                        );
                    }

                    $report->update(['activity_date' => $date]);
                }

                // Verify every submitted spot ID belongs to this report and is editable by actor
                $submittedEditableIds = [];
                foreach ($spots as $spot) {
                    if ($spot['id'] === null) {
                        continue;
                    }
                    $sid = $spot['id'];
                    if (!isset($existingSpotsById[$sid])) {
                        throw new \RuntimeException('Titik kerja bakti tidak valid untuk laporan ini.');
                    }
                    if (!in_array($sid, $editableIds, true)) {
                        throw new \RuntimeException('Anda tidak dapat mengubah titik milik pengurus lain.');
                    }
                    $submittedEditableIds[] = $sid;
                }

                if (count($lockedIds) + count($spots) < 1) {
                    throw new \InvalidArgumentException('Laporan harus memiliki minimal satu titik kerja bakti.');
                }

                // Remove editable spots omitted from the submitted form
                $idsToDelete = array_values(array_diff($editableIds, $submittedEditableIds));
                if ($idsToDelete !== []) {
                    $this->database->table('community_service_spots')
                        ->where('report_id', $reportId)
                        ->where('id', $idsToDelete)
                        ->delete();
                }

                // Update or insert submitted spots (original author_id is always preserved on update)
                foreach ($spots as $index => $spot) {
                    if ($spot['id'] !== null) {
                        $updateData = [
                            'title' => $spot['title'],
                            'description' => $spot['description'],
                        ];
                        if ($isSuperAdmin) {
                            $updateData['sort_order'] = $index + 1;
                        }
                        $existingSpotsById[$spot['id']]->update($updateData);
                    } else {
                        $sortOrder = $isSuperAdmin ? ($index + 1) : ++$maxSpotSort;
                        $this->database->table('community_service_spots')->insert([
                            'report_id' => $reportId,
                            'author_id' => $actorId,
                            'title' => $spot['title'],
                            'description' => $spot['description'],
                            'sort_order' => $sortOrder,
                        ]);
                    }
                }

                // Delete selected existing photos (only uploader or super_admin)
                $cleanDeletePhotoIds = array_values(array_unique(array_filter(
                    $deletePhotoIds,
                    static fn(int $id): bool => $id > 0,
                )));

                if ($cleanDeletePhotoIds !== []) {
                    $rowsToDelete = $this->database->table('community_service_photos')
                        ->where('report_id', $reportId)
                        ->where('id', $cleanDeletePhotoIds)
                        ->fetchAll();

                    $confirmedIds = [];
                    foreach ($rowsToDelete as $pRow) {
                        $uploadedBy = $pRow->uploaded_by !== null ? (int) $pRow->uploaded_by : null;
                        if (!$isSuperAdmin && $uploadedBy !== $actorId) {
                            throw new \RuntimeException('Anda tidak dapat menghapus foto yang diunggah oleh pengurus lain.');
                        }
                        $confirmedIds[] = (int) $pRow->id;
                        $filesToUnlinkAfterCommit[] = (string) $pRow->file_path;
                    }

                    if ($confirmedIds !== []) {
                        $this->database->table('community_service_photos')
                            ->where('report_id', $reportId)
                            ->where('id', $confirmedIds)
                            ->delete();
                    }
                }

                // Touch updated_at on the parent report
                $report->update(['updated_at' => new SqlLiteral('CURRENT_TIMESTAMP')]);
            }

            // Persist newly uploaded photos
            if ($photosToSave !== []) {
                $uploadDir = $this->ensureUploadDirectory();
                $maxPhotoSort = (int) ($this->database->table('community_service_photos')
                    ->where('report_id', $reportId)
                    ->max('sort_order') ?? 0);

                foreach ($photosToSave as $entry) {
                    /** @var FileUpload $file */
                    $file = $entry['file'];
                    $ext = $entry['ext'];
                    $filename = bin2hex(random_bytes(16)) . '.' . $ext;
                    $relativePath = self::UPLOAD_SUBDIR . '/' . $filename;
                    $destination = $uploadDir . DIRECTORY_SEPARATOR . $filename;

                    $file->move($destination);
                    $writtenFiles[] = $relativePath;

                    $this->database->table('community_service_photos')->insert([
                        'report_id' => $reportId,
                        'uploaded_by' => $actorId,
                        'file_path' => $relativePath,
                        'original_name' => mb_substr($file->getUntrustedName(), 0, 255),
                        'file_size' => (int) $file->getSize(),
                        'mime_type' => $entry['mime'],
                        'sort_order' => ++$maxPhotoSort,
                    ]);
                }
            }

            $this->database->commit();
        } catch (\Throwable $e) {
            if ($this->database->getConnection()->getPdo()->inTransaction()) {
                $this->database->rollBack();
            }
            $this->unlinkRelativeFiles($writtenFiles);
            throw $e;
        }

        // Only remove old files from disk after the DB commit succeeds
        $this->unlinkRelativeFiles($filesToUnlinkAfterCommit);

        return $reportId;
    }

    /**
     * Deletes an entire report and its photos.
     * Regular admins can delete only when every spot in the report was written by them.
     */
    public function deleteReport(int $reportId, int $actorId): void
    {
        $actor = $this->requireWriter($actorId);
        $isSuperAdmin = $actor->role === 'super_admin';

        $photoPaths = [];

        $this->database->beginTransaction();
        try {
            $report = $this->database->table('community_service_reports')->get($reportId);
            if (!$report) {
                throw new \RuntimeException('Laporan kerja bakti tidak ditemukan.');
            }

            if (!$isSuperAdmin) {
                $spotRows = $this->database->table('community_service_spots')
                    ->select('author_id')
                    ->where('report_id', $reportId)
                    ->fetchAll();

                if (count($spotRows) === 0) {
                    if ($report->created_by === null || (int) $report->created_by !== $actorId) {
                        throw new \RuntimeException('Anda tidak memiliki izin untuk menghapus laporan ini.');
                    }
                } else {
                    foreach ($spotRows as $row) {
                        if ($row->author_id === null || (int) $row->author_id !== $actorId) {
                            throw new \RuntimeException(
                                'Laporan hanya dapat dihapus jika seluruh titik kerja bakti ditulis oleh Anda.',
                            );
                        }
                    }
                }
            }

            $photoRows = $this->database->table('community_service_photos')
                ->select('file_path, uploaded_by')
                ->where('report_id', $reportId)
                ->fetchAll();

            if (!$isSuperAdmin) {
                foreach ($photoRows as $pRow) {
                    if ($pRow->uploaded_by === null || (int) $pRow->uploaded_by !== $actorId) {
                        throw new \RuntimeException(
                            'Laporan hanya dapat dihapus jika seluruh foto dokumentasi juga diunggah oleh Anda.',
                        );
                    }
                }
            }

            foreach ($photoRows as $pRow) {
                $photoPaths[] = (string) $pRow->file_path;
            }

            $report->delete();
            $this->database->commit();
        } catch (\Throwable $e) {
            if ($this->database->getConnection()->getPdo()->inTransaction()) {
                $this->database->rollBack();
            }
            throw $e;
        }

        $this->unlinkRelativeFiles($photoPaths);
    }

    /**
     * Fetches a paginated list of reports for Admin or Front display.
     *
     * @return array{
     *   reports: list<object{
     *     id: int,
     *     activityDate: string,
     *     activityDateLabel: string,
     *     updatedAtLabel: string,
     *     spotCount: int,
     *     spotCountWord: string,
     *     canDelete: bool,
     *     spots: list<object{id: int, title: string, description: string, authorId: ?int, authorLabel: string, isOwner: bool, isEditable: bool}>,
     *     photos: list<object{id: int, filePath: string, originalName: string, fileSize: int, uploadedBy: ?int}>,
     *   }>,
     *   page: int,
     *   perPage: int,
     *   totalReports: int,
     *   totalPages: int,
     *   rangeStart: int,
     *   rangeEnd: int,
     *   paginationPages: list<?int>,
     * }
     */
    public function getReportsPage(
        int $page = 1,
        int $perPage = 5,
        string $search = '',
        string $sort = 'terbaru',
        ?int $actorId = null,
        bool $isSuperAdmin = false,
        bool $canWrite = false,
        bool $includeAuthors = false,
    ): array {
        $perPage = max(1, min(50, $perPage));
        $page = max(1, $page);
        $direction = $sort === 'terlama' ? 'ASC' : 'DESC';

        [$whereSql, $params] = $this->buildSearchCondition($search, $includeAuthors);

        $fromSql = 'FROM community_service_reports r '
            . 'LEFT JOIN community_service_spots s ON s.report_id = r.id ';
        if ($includeAuthors) {
            $fromSql .= 'LEFT JOIN users u ON u.id = s.author_id ';
        }

        $totalReports = (int) $this->database->query(
            "SELECT COUNT(DISTINCT r.id) {$fromSql} {$whereSql}",
            ...$params,
        )->fetchField();

        $totalPages = $totalReports > 0 ? (int) ceil($totalReports / $perPage) : 1;
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        if ($totalReports === 0) {
            return [
                'reports' => [],
                'page' => 1,
                'perPage' => $perPage,
                'totalReports' => 0,
                'totalPages' => 1,
                'rangeStart' => 0,
                'rangeEnd' => 0,
                'paginationPages' => [],
            ];
        }

        $idRows = $this->database->query(
            "SELECT DISTINCT r.id, r.activity_date {$fromSql} {$whereSql} "
                . "ORDER BY r.activity_date {$direction}, r.id {$direction} "
                . 'LIMIT ? OFFSET ?',
            ...[...$params, $perPage, $offset],
        )->fetchAll();

        $reportIds = [];
        foreach ($idRows as $row) {
            $reportIds[] = (int) $row->id;
        }

        $reportRowsById = [];
        foreach ($this->database->table('community_service_reports')->where('id', $reportIds) as $row) {
            $reportRowsById[(int) $row->id] = $row;
        }

        $spotsByReport = [];
        $authorIds = [];
        $spotRows = $this->database->table('community_service_spots')
            ->where('report_id', $reportIds)
            ->order('sort_order ASC, id ASC')
            ->fetchAll();

        foreach ($spotRows as $row) {
            $rid = (int) $row->report_id;
            $spotsByReport[$rid][] = $row;
            if ($includeAuthors && $row->author_id !== null) {
                $authorIds[] = (int) $row->author_id;
            }
        }

        $authorLabels = $includeAuthors ? $this->loadAuthorLabels($authorIds) : [];

        $photosByReport = [];
        $photoRows = $this->database->table('community_service_photos')
            ->where('report_id', $reportIds)
            ->order('sort_order ASC, id ASC')
            ->fetchAll();

        foreach ($photoRows as $row) {
            $photosByReport[(int) $row->report_id][] = $row;
        }

        $reports = [];
        foreach ($reportIds as $rid) {
            $report = $reportRowsById[$rid] ?? null;
            if (!$report) {
                continue;
            }

            $spots = [];
            $allSpotsOwnedByActor = true;
            foreach ($spotsByReport[$rid] ?? [] as $sRow) {
                $authorId = $sRow->author_id !== null ? (int) $sRow->author_id : null;
                $isOwner = $actorId !== null && $authorId === $actorId;
                if (!$isOwner) {
                    $allSpotsOwnedByActor = false;
                }

                $spots[] = (object) [
                    'id' => (int) $sRow->id,
                    'title' => (string) $sRow->title,
                    'description' => (string) $sRow->description,
                    'authorId' => $authorId,
                    'authorLabel' => $includeAuthors
                        ? ($authorId !== null
                            ? ($authorLabels[$authorId] ?? 'Pengurus tidak dikenal')
                            : 'Akun telah dihapus')
                        : '',
                    'isOwner' => $isOwner,
                    'isEditable' => $canWrite && ($isSuperAdmin || $isOwner),
                ];
            }

            $photos = [];
            $allPhotosOwnedByActor = true;
            foreach ($photosByReport[$rid] ?? [] as $pRow) {
                $uploadedBy = $pRow->uploaded_by !== null ? (int) $pRow->uploaded_by : null;
                if ($actorId === null || $uploadedBy !== $actorId) {
                    $allPhotosOwnedByActor = false;
                }

                $photos[] = (object) [
                    'id' => (int) $pRow->id,
                    'filePath' => (string) $pRow->file_path,
                    'originalName' => (string) $pRow->original_name,
                    'fileSize' => (int) $pRow->file_size,
                    'uploadedBy' => $uploadedBy,
                ];
            }

            $activityDate = $report->activity_date instanceof \DateTimeInterface
                ? $report->activity_date->format('Y-m-d')
                : (string) $report->activity_date;

            $updatedAt = $report->updated_at instanceof \DateTimeInterface
                ? $report->updated_at->format('Y-m-d H:i:s')
                : (string) $report->updated_at;

            $canDelete = $canWrite && (
                $isSuperAdmin
                || (
                    $actorId !== null
                    && $allPhotosOwnedByActor
                    && (count($spots) === 0
                        ? ($report->created_by !== null && (int) $report->created_by === $actorId)
                        : $allSpotsOwnedByActor)
                )
            );

            $spotCount = count($spots);

            $reports[] = (object) [
                'id' => $rid,
                'activityDate' => $activityDate,
                'activityDateLabel' => self::formatIndonesianDate($activityDate),
                'updatedAtLabel' => self::formatIndonesianDateTime($updatedAt),
                'spotCount' => $spotCount,
                'spotCountWord' => self::numberToWordsId($spotCount),
                'canDelete' => $canDelete,
                'spots' => $spots,
                'photos' => $photos,
            ];
        }

        return [
            'reports' => $reports,
            'page' => $page,
            'perPage' => $perPage,
            'totalReports' => $totalReports,
            'totalPages' => $totalPages,
            'rangeStart' => $offset + 1,
            'rangeEnd' => min($totalReports, $offset + count($reports)),
            'paginationPages' => self::buildPaginationPages($page, $totalPages),
        ];
    }

    /**
     * @return array{0: string, 1: list<int|string>}
     */
    private function buildSearchCondition(string $search, bool $includeAuthors): array
    {
        $q = trim($search);
        if ($q === '') {
            return ['', []];
        }

        $like = '%' . addcslashes($q, '\\%_') . '%';
        $orParts = [
            's.title LIKE ?',
            's.description LIKE ?',
            "DATE_FORMAT(r.activity_date, '%Y-%m-%d') LIKE ?",
        ];
        $params = [$like, $like, $like];

        if ($includeAuthors) {
            $orParts[] = 'u.full_name LIKE ?';
            $orParts[] = 'u.nickname LIKE ?';
            $params[] = $like;
            $params[] = $like;
        }

        // Recognize Indonesian date queries (e.g. "rabu", "desember 2026", "rabu, 30 desember 2026")
        $dayMap = [
            'minggu' => 1,
            'ahad' => 1,
            'senin' => 2,
            'selasa' => 3,
            'rabu' => 4,
            'kamis' => 5,
            'jumat' => 6,
            "jum'at" => 6,
            'sabtu' => 7,
        ];
        $monthMap = [
            'januari' => 1,
            'februari' => 2,
            'maret' => 3,
            'april' => 4,
            'mei' => 5,
            'juni' => 6,
            'juli' => 7,
            'agustus' => 8,
            'september' => 9,
            'oktober' => 10,
            'november' => 11,
            'desember' => 12,
        ];

        $tokens = preg_split('/[\s,.\-\/]+/', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $dayOfWeek = null;
        $dayNum = null;
        $monthNum = null;
        $yearNum = null;
        $isDateOnly = $tokens !== [];

        foreach ($tokens as $tok) {
            if (isset($dayMap[$tok]) && $dayOfWeek === null) {
                $dayOfWeek = $dayMap[$tok];
            } elseif (isset($monthMap[$tok]) && $monthNum === null) {
                $monthNum = $monthMap[$tok];
            } elseif (preg_match('/^(19|20|21)\d{2}$/', $tok) === 1 && $yearNum === null) {
                $yearNum = (int) $tok;
            } elseif (preg_match('/^\d{1,2}$/', $tok) === 1 && (int) $tok >= 1 && (int) $tok <= 31 && $dayNum === null) {
                $dayNum = (int) $tok;
            } else {
                $isDateOnly = false;
                break;
            }
        }

        // Require at least one day name, month name, or 4-digit year so bare numbers like "30" stay text-only
        $hasAnchor = $dayOfWeek !== null || $monthNum !== null || $yearNum !== null;
        if ($isDateOnly && $hasAnchor) {
            $dateParts = [];
            if ($dayOfWeek !== null) {
                $dateParts[] = 'DAYOFWEEK(r.activity_date) = ?';
                $params[] = $dayOfWeek;
            }
            if ($dayNum !== null) {
                $dateParts[] = 'DAY(r.activity_date) = ?';
                $params[] = $dayNum;
            }
            if ($monthNum !== null) {
                $dateParts[] = 'MONTH(r.activity_date) = ?';
                $params[] = $monthNum;
            }
            if ($yearNum !== null) {
                $dateParts[] = 'YEAR(r.activity_date) = ?';
                $params[] = $yearNum;
            }
            $orParts[] = '(' . implode(' AND ', $dateParts) . ')';
        }

        return ['WHERE (' . implode(' OR ', $orParts) . ')', $params];
    }

    /**
     * Returns page numbers with `null` representing an ellipsis ("…").
     *
     * @return list<?int>
     */
    public static function buildPaginationPages(int $currentPage, int $totalPages): array
    {
        if ($totalPages <= 1) {
            return [];
        }

        if ($totalPages <= 7) {
            return range(1, $totalPages);
        }

        $windowStart = max(1, $currentPage - 1);
        $windowEnd = min($totalPages, $currentPage + 1);

        if ($currentPage <= 2) {
            $windowEnd = 3;
        } elseif ($currentPage >= $totalPages - 1) {
            $windowStart = $totalPages - 2;
        }

        $pages = [1];

        if ($windowStart > 2) {
            $pages[] = null;
        }

        for ($p = max(2, $windowStart); $p <= min($totalPages - 1, $windowEnd); $p++) {
            $pages[] = $p;
        }

        if ($windowEnd < $totalPages - 1) {
            $pages[] = null;
        }

        $pages[] = $totalPages;

        return $pages;
    }

    public static function formatIndonesianDate(string $ymd): string
    {
        $days = [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        ];
        $months = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($ymd));
        if (!$dt) {
            return $ymd;
        }

        return sprintf(
            '%s, %d %s %s',
            $days[(int) $dt->format('N')],
            (int) $dt->format('j'),
            $months[(int) $dt->format('n')],
            $dt->format('Y'),
        );
    }

    public static function formatIndonesianDateTime(string $ymdHis): string
    {
        $days = [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        ];
        $months = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        $dt = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', trim($ymdHis))
            ?: date_create_immutable(trim($ymdHis));
        if (!$dt) {
            return $ymdHis;
        }

        return sprintf(
            '%s, %d %s %s, jam %s',
            $days[(int) $dt->format('N')],
            (int) $dt->format('j'),
            $months[(int) $dt->format('n')],
            $dt->format('Y'),
            $dt->format('H.i'),
        );
    }

    public static function numberToWordsId(int $n): string
    {
        $num = max(0, $n);
        $satuan = [
            'nol',
            'satu',
            'dua',
            'tiga',
            'empat',
            'lima',
            'enam',
            'tujuh',
            'delapan',
            'sembilan',
            'sepuluh',
            'sebelas',
        ];

        if ($num < 12) {
            return $satuan[$num];
        }
        if ($num < 20) {
            return $satuan[$num - 10] . ' belas';
        }
        if ($num < 100) {
            $puluh = intdiv($num, 10);
            $sisa = $num % 10;
            return $sisa === 0
                ? $satuan[$puluh] . ' puluh'
                : $satuan[$puluh] . ' puluh ' . $satuan[$sisa];
        }
        if ($num < 200) {
            $sisa = $num - 100;
            return $sisa === 0 ? 'seratus' : 'seratus ' . self::numberToWordsId($sisa);
        }
        if ($num < 1000) {
            $ratus = intdiv($num, 100);
            $sisa = $num % 100;
            return $sisa === 0
                ? $satuan[$ratus] . ' ratus'
                : $satuan[$ratus] . ' ratus ' . self::numberToWordsId($sisa);
        }

        return (string) $num;
    }

    private function validateDate(string $activityDate): string
    {
        $trimmed = trim($activityDate);
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);
        if (!$dt || $dt->format('Y-m-d') !== $trimmed) {
            throw new \InvalidArgumentException('Tanggal kerja bakti tidak valid.');
        }

        return $trimmed;
    }

    /**
     * @param list<array{id: ?int, title: string, description: string}> $submittedSpots
     * @return list<array{id: ?int, title: string, description: string}>
     */
    private function validateSpots(array $submittedSpots, bool $isCreate): array
    {
        $normalized = [];
        $seenIds = [];

        foreach ($submittedSpots as $spot) {
            $id = $isCreate ? null : ($spot['id'] ?? null);
            $title = trim($spot['title'] ?? '');
            $description = trim($spot['description'] ?? '');

            if ($title === '' || $description === '') {
                throw new \InvalidArgumentException('Setiap titik kerja bakti wajib memiliki lokasi dan uraian pekerjaan.');
            }
            if (mb_strlen($title) > self::MAX_TITLE_LENGTH) {
                throw new \InvalidArgumentException('Nama titik / lokasi maksimal 150 karakter.');
            }
            if (mb_strlen($description) > self::MAX_DESCRIPTION_LENGTH) {
                throw new \InvalidArgumentException('Uraian pekerjaan terlalu panjang (maksimal 5000 karakter).');
            }

            if ($id !== null) {
                if (isset($seenIds[$id])) {
                    throw new \InvalidArgumentException('Terdapat duplikasi ID titik kerja bakti.');
                }
                $seenIds[$id] = true;
            }

            $normalized[] = [
                'id' => $id,
                'title' => $title,
                'description' => $description,
            ];
        }

        return $normalized;
    }

    /**
     * @param array<mixed> $uploadedPhotos
     * @return list<array{file: FileUpload, mime: string, ext: string}>
     */
    private function validateUploadedPhotos(array $uploadedPhotos): array
    {
        $valid = [];

        foreach ($uploadedPhotos as $item) {
            if (!($item instanceof FileUpload) || $item->getError() === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            if (!$item->isOk()) {
                throw new \InvalidArgumentException('Salah satu foto gagal diunggah. Pastikan ukurannya tidak melebihi batas server.');
            }

            if ($item->getSize() > self::MAX_PHOTO_BYTES) {
                $maxKb = (int) round(self::MAX_PHOTO_BYTES / 1024);
                throw new \InvalidArgumentException("Ukuran setiap foto tidak boleh melebihi {$maxKb} KB.");
            }

            $mime = $item->getContentType();
            if ($mime === null || !isset(self::ALLOWED_PHOTO_MIMES[$mime]) || !$item->isImage()) {
                throw new \InvalidArgumentException('Format foto tidak didukung. Gunakan JPG, PNG, atau WebP.');
            }

            $valid[] = [
                'file' => $item,
                'mime' => $mime,
                'ext' => self::ALLOWED_PHOTO_MIMES[$mime],
            ];
        }

        return $valid;
    }

    /**
     * @param list<int> $authorIds
     * @return array<int, string>
     */
    private function loadAuthorLabels(array $authorIds): array
    {
        $uniqueIds = array_values(array_unique($authorIds));
        if ($uniqueIds === []) {
            return [];
        }

        $rows = $this->database->table('users')
            ->select('id, phone, full_name, nickname, way_of_address')
            ->where('id', $uniqueIds)
            ->fetchAll();

        $labels = [];
        foreach ($rows as $row) {
            $sapaan = $row->way_of_address
                ? (UserFacade::WAY_OF_ADDRESS_OPTIONS[$row->way_of_address] ?? $row->way_of_address)
                : '';
            $name = $row->nickname ?: ($row->full_name ?: $row->phone);
            $labels[(int) $row->id] = trim($sapaan . ' ' . $name);
        }

        return $labels;
    }

    private function ensureUploadDirectory(): string
    {
        $dir = $this->wwwDir . DIRECTORY_SEPARATOR . self::UPLOAD_SUBDIR;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Direktori unggahan foto tidak dapat dibuat.');
        }

        $resolved = realpath($dir);
        if (!$resolved) {
            throw new \RuntimeException('Direktori unggahan foto tidak dapat diakses.');
        }

        return $resolved;
    }

    /**
     * @param list<string> $relativePaths
     */
    private function unlinkRelativeFiles(array $relativePaths): void
    {
        if ($relativePaths === []) {
            return;
        }

        $uploadRoot = realpath($this->wwwDir . DIRECTORY_SEPARATOR . self::UPLOAD_SUBDIR);
        if (!$uploadRoot) {
            return;
        }

        foreach ($relativePaths as $relativePath) {
            $fullPath = realpath($this->wwwDir . DIRECTORY_SEPARATOR . ltrim($relativePath, '/'));
            if (
                $fullPath
                && str_starts_with($fullPath, $uploadRoot . DIRECTORY_SEPARATOR)
                && is_file($fullPath)
            ) {
                @unlink($fullPath);
            }
        }
    }
}
