/**
 * @file
 * Turns the availability calendars of LabRes into FullCalendar calendars.
 */

((Drupal, drupalSettings, once, FullCalendar) => {
  /**
   * Returns the current wall-clock time in the time zone, without an offset.
   *
   * Without a time zone plugin FullCalendar would take "now" from the
   * browser's time zone, which may differ from the site's.
   */
  const now = (timeZone) => {
    const parts = new Intl.DateTimeFormat('en-GB', {
      timeZone,
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
      hourCycle: 'h23',
    }).formatToParts(new Date());
    const time = Object.fromEntries(parts.map((part) => [part.type, part.value]));
    return `${time.year}-${time.month}-${time.day}T${time.hour}:${time.minute}:${time.second}`;
  };

  /**
   * Opens the booking form for the selected time.
   *
   * A click selects a single step, so a shorter selection is lengthened to
   * the resource's minimum duration, as far as its free period reaches.
   */
  const book = (calendar, selection, url, minutes) => {
    const period = calendar.getEvents().find((event) => event.groupId === 'free' && event.start <= selection.start && selection.end <= event.end);
    const shortest = Math.min(selection.start.getTime() + minutes * 60000, period?.end ?? selection.end);
    // wall-clock times such as "2026-12-08T10:00:00"
    const end = calendar.formatIso(new Date(Math.max(selection.end, shortest)));
    const date = selection.startStr.slice(0, 10);
    const target = new URL(url, window.location.origin);
    target.searchParams.set('date', date);
    target.searchParams.set('start', selection.startStr.slice(11, 16));
    // a selection that ends at midnight ends on the next day
    target.searchParams.set('end', end.startsWith(date) ? end.slice(11, 16) : '24:00');
    window.location.assign(target);
  };

  /**
   * Moves the calendar to the first day with free time in the next 4 weeks.
   *
   * The current week may have nothing left to book, e.g. on a closed Sunday.
   * When that day is already shown, the calendar stays where it is.
   */
  const showFirstFree = async (calendar, url, today) => {
    const end = new Date(`${today}T00:00:00Z`);
    end.setUTCDate(end.getUTCDate() + 28);
    const target = new URL(url, window.location.origin);
    target.search = new URLSearchParams({ start: today, end: end.toISOString().slice(0, 10) });
    const response = await fetch(target);
    const free = response.ok && (await response.json()).find((event) => event.groupId === 'free');
    if (free) {
      calendar.gotoDate(free.start.slice(0, 10));
    }
  };

  const hours = { hour: '2-digit', minute: '2-digit', hour12: false };

  // a week's seven columns are too narrow to read on a phone
  const narrow = window.matchMedia('(max-width: 47.99rem)');

  /**
   * Starts a calendar on each element with the class "lab-calendar".
   */
  Drupal.behaviors.labCalendar = {
    attach(context) {
      once('lab-calendar', '.lab-calendar', context).forEach((element) => {
        const settings = drupalSettings.labCalendar;
        const bookUrl = element.dataset.book;
        const calendar = new FullCalendar.Calendar(element, {
          ...settings,
          now: () => now(settings.timeZone),
          initialView: narrow.matches ? 'timeGridDay' : 'timeGridWeek',
          headerToolbar: {
            start: 'prev,next today',
            center: 'title',
            end: 'timeGridDay,timeGridWeek,dayGridMonth',
          },
          allDaySlot: false,
          height: 'auto',
          nowIndicator: true,
          navLinks: true,
          slotDuration: '00:30',
          snapDuration: '00:15',
          slotLabelFormat: hours,
          eventTimeFormat: hours,
          events: element.dataset.events,
          // a time can be selected only inside one free period
          selectable: Boolean(bookUrl),
          selectConstraint: 'free',
          select: (selection) => book(calendar, selection, bookUrl, Number(element.dataset.minDuration)),
          // short events cut their titles, so the full one shows on hover
          eventDidMount: (info) => {
            info.el.title = info.event.title;
          },
        });
        calendar.render();
        if (bookUrl) {
          showFirstFree(calendar, element.dataset.events, now(settings.timeZone).slice(0, 10));
        }
        // FullCalendar measures itself only when the window is resized, but
        // the page can also get narrower, e.g. when a sidebar opens
        let width = 0;
        new ResizeObserver(([entry]) => {
          if (entry.contentRect.width !== width) {
            width = entry.contentRect.width;
            calendar.updateSize();
          }
        }).observe(element);
      });
    },
  };
})(Drupal, drupalSettings, once, FullCalendar);
