/**
 * @file
 * Updates the resource catalogue in place, without reloading the page.
 *
 * The server renders the filtered page as before: this script fetches it in
 * the background and swaps only the changed parts, so the page keeps its
 * scroll position and the filter keeps its focus. Without JavaScript the
 * links load as usual and the form is sent with its Filter button.
 */

((Drupal, once) => {
  // the request of an older change is cancelled by a newer one
  let controller;

  /**
   * Returns the catalogue URL for the current values of the filter form.
   */
  const filterUrl = (form) => {
    const url = new URL(form.action);
    // empty filters are left out to keep the address short
    const values = [...new FormData(form)].filter(([, value]) => value !== '');
    url.search = new URLSearchParams(values).toString();
    return url;
  };

  /**
   * Replaces the given parts of the catalogue with those of the page at the URL.
   *
   * Returns true once the parts are replaced. On an error the page at the URL
   * is loaded the usual way.
   */
  const load = async (url, selectors) => {
    controller?.abort();
    controller = new AbortController();
    document.querySelector('.lab-catalogue-results').setAttribute('aria-busy', 'true');
    try {
      const response = await fetch(url, { signal: controller.signal });
      if (!response.ok) {
        throw new Error(response.statusText);
      }
      const page = new DOMParser().parseFromString(await response.text(), 'text/html');
      selectors.forEach((selector) => {
        document.querySelector(selector).replaceWith(page.querySelector(selector));
      });
      window.history.replaceState(null, '', url);
      // the language switcher keeps the filters, as after a full page load
      document.querySelectorAll('.language-switcher-language-url a').forEach((link) => {
        link.search = new URL(url).search;
      });
      // the parts are siblings, so their parent gets the behaviours
      Drupal.attachBehaviors(document.querySelector('.lab-catalogue-results').parentElement);
      Drupal.announce(document.querySelector('.lab-result-count, .lab-empty').textContent);
      return true;
    } catch (error) {
      // anything but a cancelled request loads the page the usual way
      if (error.name !== 'AbortError') {
        window.location.assign(url);
      }
      return false;
    }
  };

  /**
   * Filters the catalogue live and opens its tabs in place.
   */
  Drupal.behaviors.labCatalogue = {
    attach(context) {
      once('lab-catalogue', 'form.lab-filters', context).forEach((form) => {
        let requested = filterUrl(form).search;
        let timer;

        const update = () => {
          clearTimeout(timer);
          const url = filterUrl(form);
          // a form replaced by a tab or reset click has nothing more to send
          if (!form.isConnected || !form.checkValidity() || url.search === requested) {
            return;
          }
          requested = url.search;
          load(url, ['.lab-kind-tabs', '.lab-catalogue-results']);
        };

        // lists apply at once, typed values after a short pause
        form.addEventListener('input', (event) => {
          clearTimeout(timer);
          timer = setTimeout(update, event.target.matches('select') ? 0 : 400);
        });
        form.addEventListener('submit', (event) => {
          event.preventDefault();
          update();
        });
      });

      // a tab or reset click changes the form too, so it is replaced as well
      once('lab-catalogue-link', '.lab-kind-tab, .lab-filters__reset', context).forEach((link) => {
        link.addEventListener('click', async (event) => {
          // a click with a modifier key still opens a new tab or window
          if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
          }
          event.preventDefault();
          if (await load(link.href, ['.lab-kind-tabs', 'form.lab-filters', '.lab-catalogue-results'])) {
            // the clicked link was replaced, so its new copy gets the focus
            document.querySelector(link.matches('.lab-kind-tab') ? '.lab-kind-tab[aria-current]' : '.lab-filters__reset').focus();
          }
        });
      });
    },
  };
})(Drupal, once);
