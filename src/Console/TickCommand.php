<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Console;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Results;
use Flarum\Console\AbstractCommand;
use Psr\Log\LoggerInterface;

/**
 * `php flarum rosette:tick`, every five minutes from Flarum's scheduler: "judging is open" alerts,
 * results when judging closes, prizes and result alerts when they are final. Without the scheduler the
 * same steps run when someone opens the contest; this makes them happen on time.
 */
class TickCommand extends AbstractCommand
{
    public function __construct(private readonly Results $results, private readonly LoggerInterface $logger)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('rosette:tick')->setDescription('Opens judging, writes results and makes them final when each is due.');
    }

    protected function fire(): int
    {
        $due = Contest::query()->whereNotNull('published_at')->whereNull('final_at')
            ->where('submissions_close_at', '<=', Carbon::now())->orderBy('id')->lazyById(100);
        foreach ($due as $contest) {
            // One contest that fails is logged and skipped: the others still get their step on time.
            try {
                $this->results->catchUp($contest);
            } catch (\Throwable $e) {
                $this->logger->error("rosette:tick could not process contest {$contest->id}: {$e->getMessage()}", ['exception' => $e]);
            }
        }

        return 0;
    }
}
