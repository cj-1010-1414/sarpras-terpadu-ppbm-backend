<?php

declare(strict_types=1);

namespace App\Model;

final class DuplicateReportDateException extends \RuntimeException
{
    public function __construct(
        public readonly int $existingReportId,
        string $message = 'Laporan untuk tanggal tersebut sudah tersedia.',
    ) {
        parent::__construct($message);
    }
}
