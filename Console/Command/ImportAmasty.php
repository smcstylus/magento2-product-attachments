<?php
/**
 * SMCstylus_ProductAttachments – Amasty import command.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Console\Command;

use SMCstylus\ProductAttachments\Model\Import\Amasty\Importer;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ImportAmasty extends Command
{
    public function __construct(private readonly Importer $importer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('smcstylus:attachments:import-amasty')
            ->setDescription('Copies the Amasty Product Attachments into this module (read only on the Amasty side)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only print the report')
            ->addOption('ids', null, InputOption::VALUE_REQUIRED, 'Comma separated Amasty file ids; default all')
            ->addOption('restore-link-stores', null, InputOption::VALUE_NONE,
                'Only put the product links of files imported before 1.4.0 back on their Amasty store views (and the visibility back to Amasty\'s)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption('restore-link-stores')) {
            $dry = (bool)$input->getOption('dry-run');
            $r = $this->importer->restoreLinkStores($dry);
            $output->writeln(sprintf('%d imported file(s) checked, %d %s.', $r['files'], $r['changed'], $dry ? 'would change' : 'changed'));

            return Command::SUCCESS;
        }
        $given = $input->getOption('ids');
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)$given)), static fn(int $i): bool => $i > 0)));
        if ($given !== null && !$ids) {
            $output->writeln('<error>--ids has no valid Amasty file id (positive numbers separated by commas). Nothing was imported.</error>');

            return Command::FAILURE;
        }
        try {
            $report = $this->importer->run((bool)$input->getOption('dry-run'), $ids);
        } catch (\Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }
        $output->write($report->text());

        return $report->hasProblems() ? Command::FAILURE : Command::SUCCESS;
    }
}
