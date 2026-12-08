<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * One page of a directory view (FR-DIR-016 to FR-DIR-022): the view, its order, what narrows it and
 * which page. Name and function narrow by the start of a word, case and accents ignored; a group
 * narrows to its direct members.
 */
final readonly class DirectoryQuery
{
    public function __construct(
        public DirectoryView $view = DirectoryView::Alphabetical,
        public DirectorySort $sort = DirectorySort::FamilyName,
        public bool $descending = false,
        public string $name = '',
        public string $function = '',
        public ?int $group = null,
        public int $page = 1,
        public int $size = 50,
    ) {}
}
