<?php
/**
 * SMCstylus_ProductAttachments – Download aggregation command.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Console\Command;

use SMCstylus\ProductAttachments\Model\Download\Aggregator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class AggregateDownloads extends Command
{
    public function __construct(private readonly Aggregator $aggregator)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('smcstylus:attachments:aggregate')
            ->setDescription('Recounts the daily download totals from the raw rows (safe to repeat; today is skipped)')
            ->addOption('from', null, InputOption::VALUE_REQUIRED, 'First day, YYYY-MM-DD; default the oldest raw row')
            ->addOption('to', null, InputOption::VALUE_REQUIRED, 'Last day, YYYY-MM-DD; default yesterday');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        foreach (['from', 'to'] as $name) {
            $v = $input->getOption($name);
            $p = $v === null ? false : \DateTime::createFromFormat('!Y-m-d', (string)$v);
            if ($v !== null && (!$p || $p->format('Y-m-d') !== $v)) {
                $output->writeln("<error>--$name must be a date like 2026-05-31.</error>");

                return Command::FAILURE;
            }
        }
        $from = $input->getOption('from');
        $to = $input->getOption('to');
        if ($from !== null && $to !== null && $from > $to) {
            $output->writeln('<error>--from must not be later than --to.</error>');

            return Command::FAILURE;
        }
        $rows = $this->aggregator->aggregate($from, $to);
        $output->writeln("Affected rows (inserted, or changed counted twice; 0 = nothing to change): $rows");
        $output->writeln('Days are UTC days; today (' . gmdate('Y-m-d') . ') is skipped, it is still filling.');

        return Command::SUCCESS;
    }
}
