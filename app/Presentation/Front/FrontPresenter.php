<?php

declare(strict_types=1);

namespace App\Presentation\Front;

use App\Model\CommunityServiceReportFacade;
use Nette\Application\UI\Presenter;

final class FrontPresenter extends Presenter
{
    private const CSR_FRONT_PER_PAGE = 2;

    public function __construct(
        private CommunityServiceReportFacade $communityServiceReportFacade,
    ) {
        parent::__construct();
    }

    public function renderCommunityService(
        int $page = 1,
        string $q = '',
        string $urutkan = 'terbaru',
    ): void {
        $sort = $urutkan === 'terlama' ? 'terlama' : 'terbaru';
        $query = trim($q);

        $result = $this->communityServiceReportFacade->getReportsPage(
            page: $page,
            perPage: self::CSR_FRONT_PER_PAGE,
            search: $query,
            sort: $sort,
            includeAuthors: false,
        );

        $this->template->reports = $result['reports'];
        $this->template->q = $query;
        $this->template->sort = $sort;
        $this->template->page = $result['page'];
        $this->template->totalReports = $result['totalReports'];
        $this->template->totalPages = $result['totalPages'];
        $this->template->rangeStart = $result['rangeStart'];
        $this->template->rangeEnd = $result['rangeEnd'];
        $this->template->paginationPages = $result['paginationPages'];
    }
}
