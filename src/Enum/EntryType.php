<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Enum;

enum EntryType: string
{
    case Discussion = 'discussion';
    case Link = 'link';
    case File = 'file';
    case Build = 'build';
}
