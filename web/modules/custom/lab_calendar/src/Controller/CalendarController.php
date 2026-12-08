<?php

declare(strict_types=1);

namespace Drupal\lab_calendar\Controller;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_booking\Schedule\ScheduleRepository;
use Drupal\lab_calendar\CalendarFeed;
use Drupal\lab_calendar\CalendarRange;
use Drupal\lab_core\Entity\LabInterface;
use Drupal\lab_core\Entity\LabResourceInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Serves the events of the availability calendars as JSON.
 */
final class CalendarController implements ContainerInjectionInterface {

  use AutowireTrait;

  public function __construct(
    private readonly CalendarFeed $feed,
    private readonly ScheduleRepository $schedule,
    private readonly AccountInterface $currentUser,
  ) {}

  /**
   * Returns the events of a resource.
   */
  public function resource(LabResourceInterface $lab_resource, Request $request): JsonResponse {
    return new JsonResponse($this->feed->resourceEvents($lab_resource, $this->range($request), $this->currentUser));
  }

  /**
   * Returns the events of all resources of a laboratory.
   */
  public function lab(LabInterface $lab, Request $request): JsonResponse {
    return new JsonResponse($this->feed->labEvents($lab, $this->range($request), $this->currentUser));
  }

  /**
   * Reads the days the calendar shows from the "start" and "end" parameters.
   */
  private function range(Request $request): Interval {
    $range = CalendarRange::parse((string) $request->query->get('start'), (string) $request->query->get('end'), $this->schedule->timezone());
    return $range ?? throw new BadRequestHttpException(sprintf('The start and the end must be dates at most %d days apart.', CalendarRange::MAX_DAYS));
  }

}
