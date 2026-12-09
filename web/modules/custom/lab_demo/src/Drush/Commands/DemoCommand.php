<?php

declare(strict_types=1);

namespace Drupal\lab_demo\Drush\Commands;

use Drupal\lab_demo\DemoBookings;
use Drupal\lab_demo\DemoCatalogue;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Fills the site with demo data around the current day.
 */
#[AsCommand(
  name: 'lab:demo',
  description: 'Creates the missing demo labs, resources and users, and replaces the demo reservations with new ones around today.',
)]
final class DemoCommand extends Command {

  use AutowireTrait;

  public function __construct(
    protected readonly DemoCatalogue $catalogue,
    protected readonly DemoBookings $bookings,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->addOption('seed', NULL, InputOption::VALUE_REQUIRED, 'Seed of the random choices; the same seed on the same day gives the same reservations.', '1');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $rows = [...$this->catalogue->build(), ...$this->bookings->build((int) $input->getOption('seed'))];
    (new SymfonyStyle($input, $output))->table(['', 'Created', 'Kept', 'Removed'], $rows);
    return self::SUCCESS;
  }

}
