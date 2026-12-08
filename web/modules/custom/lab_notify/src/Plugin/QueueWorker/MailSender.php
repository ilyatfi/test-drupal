<?php

declare(strict_types=1);

namespace Drupal\lab_notify\Plugin\QueueWorker;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\Queue\SuspendQueueException;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\lab_notify\Notifier;

/**
 * Sends one queued reservation e-mail.
 *
 * The services are autowired by the create() method of PluginBase.
 */
#[QueueWorker(
  id: Notifier::QUEUE,
  title: new TranslatableMarkup('Reservation e-mails'),
  cron: ['time' => 30],
)]
class MailSender extends QueueWorkerBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly MailManagerInterface $mailManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public function processItem($data): void {
    $reservation = $this->entityTypeManager->getStorage('lab_reservation')->load($data['reservation']);
    /** @var \Drupal\user\UserInterface|null $account */
    $account = $this->entityTypeManager->getStorage('user')->load($data['to']);
    // blocked and deleted users, and those without an address, get nothing
    if (!$reservation || !$account?->isActive() || !$account->getEmail()) {
      return;
    }
    $params = [
      'reservation' => $reservation,
      'account' => $account,
      'actor' => $data['actor'],
      'note' => $data['note'],
      // no error message for whoever happens to be on the site; it is logged
      '_error_message' => FALSE,
    ];
    $message = $this->mailManager->mail('lab_notify', $data['key'], $account->getEmail(), $account->getPreferredLangcode(), $params);
    if (!$message['result']) {
      // the mail server is probably down, so the rest waits too
      throw new SuspendQueueException('The mail server did not accept the e-mail.');
    }
  }

}
