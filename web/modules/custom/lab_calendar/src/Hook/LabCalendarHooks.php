<?php

declare(strict_types=1);

namespace Drupal\lab_calendar\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\lab_booking\Schedule\ScheduleRepository;
use Drupal\lab_core\Entity\LabInterface;
use Drupal\lab_core\Entity\LabResourceInterface;

/**
 * Adds the availability calendars to the pages of resources and laboratories.
 */
class LabCalendarHooks {

  use StringTranslationTrait;

  public function __construct(
    protected readonly ScheduleRepository $schedule,
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly LanguageManagerInterface $languageManager,
    protected readonly AccountInterface $currentUser,
  ) {}

  /**
   * Implements hook_ENTITY_TYPE_view() for lab_resource.
   *
   * The calendar of a bookable resource shows its free periods, and
   * selecting a time in one of them opens the booking form for that time.
   */
  #[Hook('lab_resource_view')]
  public function labResourceView(array &$build, LabResourceInterface $resource, EntityViewDisplayInterface $display, string $view_mode): void {
    if ($view_mode === 'full') {
      $parameters = ['lab_resource' => $resource->id()];
      $book = $resource->isBookable() ? Url::fromRoute('lab_booking.book', $parameters) : NULL;
      $build['calendar'] = $this->calendar(Url::fromRoute('lab_calendar.resource_events', $parameters), $book, $resource->getMinDuration());
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_view() for lab.
   */
  #[Hook('lab_view')]
  public function labView(array &$build, LabInterface $lab, EntityViewDisplayInterface $display, string $view_mode): void {
    if ($view_mode === 'full') {
      $build['calendar'] = $this->calendar(Url::fromRoute('lab_calendar.lab_events', ['lab' => $lab->id()]));
    }
  }

  /**
   * Builds a calendar section, which lab-calendar.js turns into FullCalendar.
   *
   * @param \Drupal\Core\Url $events
   *   The JSON feed of the events.
   * @param \Drupal\Core\Url|null $book
   *   The booking form of a bookable resource, whose feed has free periods.
   * @param int $min_duration
   *   The resource's minimum booking time in minutes, which a click selects.
   */
  protected function calendar(Url $events, ?Url $book = NULL, int $min_duration = 0): array {
    $access = $book ? $book->access(NULL, TRUE) : AccessResult::neutral();
    $bookable = $access->isAllowed();
    $hours = $this->schedule->openingHours();
    [$first, $last] = $hours->span() ?? ['08:00', '20:00'];
    $business_hours = [];
    foreach ($hours->openDays() as $day => $open) {
      // FullCalendar counts the days from Sunday = 0
      $business_hours[] = ['daysOfWeek' => [$day % 7], 'startTime' => $open['open'], 'endTime' => $open['close']];
    }
    $element = [
      '#type' => 'container',
      '#attributes' => ['class' => ['lab-calendar-section']],
      '#weight' => 60,
      'title' => [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Availability'),
        '#attributes' => ['class' => ['lab__section-title']],
      ],
      'hint' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('To book, select a free time in the calendar.'),
        '#access' => $bookable,
      ],
      'calendar' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => [
          'class' => ['lab-calendar'],
          'data-events' => $events->toString(),
          'data-book' => $bookable ? $book->toString() : NULL,
          'data-min-duration' => $bookable ? $min_duration : NULL,
        ],
      ],
      'legend' => $this->legend($book !== NULL),
      '#attached' => [
        'library' => ['lab_calendar/calendar'],
        // named like FullCalendar's options, which they are passed to
        'drupalSettings' => [
          'labCalendar' => [
            'locale' => $this->languageManager->getCurrentLanguage()->getId(),
            'timeZone' => $this->schedule->timezone()->getName(),
            'firstDay' => (int) $this->configFactory->get('system.date')->get('first_day'),
            'slotMinTime' => $first,
            'slotMaxTime' => $last,
            'businessHours' => $business_hours,
          ],
        ],
      ],
    ];
    CacheableMetadata::createFromObject($access)
      ->addCacheTags(['config:lab_core.settings', 'config:system.date'])
      ->addCacheContexts(['languages:language_interface', 'user.roles:authenticated'])
      ->applyTo($element);
    return $element;
  }

  /**
   * Builds the legend of the calendar's colours.
   *
   * @param bool $with_free
   *   Whether the calendar shows free periods.
   */
  protected function legend(bool $with_free): array {
    $items = array_filter([
      'free' => $with_free ? $this->t('Free') : NULL,
      'approved' => $this->t('Reserved'),
      'pending' => $this->t('Waiting for approval'),
      'mine' => $this->currentUser->isAuthenticated() ? $this->t('My reservation') : NULL,
      'closed' => $this->t('Closed'),
    ]);
    $legend = ['#theme' => 'item_list', '#items' => [], '#attributes' => ['class' => ['lab-cal-legend']]];
    foreach ($items as $kind => $label) {
      $legend['#items'][] = [
        '#markup' => $label,
        '#wrapper_attributes' => ['class' => ['lab-cal-legend__item', 'lab-cal-legend__item--' . $kind]],
      ];
    }
    return $legend;
  }

}
