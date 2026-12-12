<?php

declare(strict_types=1);

namespace Drupal\lab_core\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * The site footer: whose system it is and where to find the contacts.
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
      '#type' => 'container',
      '#attributes' => ['class' => ['lab-footer']],
      'owner' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('LabRes, University of Latvia, Faculty of Science and Technology'),
      ],
      // each laboratory page lists its e-mail and managers
      'contacts' => [
        '#type' => 'link',
        '#title' => $this->t('Laboratory contacts'),
        '#url' => Url::fromRoute('lab_core.labs'),
      ],
    ];
  }

}
