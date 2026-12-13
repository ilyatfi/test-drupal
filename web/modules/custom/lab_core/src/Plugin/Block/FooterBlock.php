<?php

declare(strict_types=1);

namespace Drupal\lab_core\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The site footer: what the system is and the year.
 */
#[Block(
  id: 'lab_core_footer',
  admin_label: new TranslatableMarkup('LabRes footer'),
)]
class FooterBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#attributes' => ['class' => ['lab-footer']],
      '#value' => $this->t('Laboratory equipment and room reservation, 2026'),
    ];
  }

}
