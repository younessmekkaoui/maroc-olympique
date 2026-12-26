/**
 * @file
 * Keeps the countdown up to date while the page stays open.
 *
 * PHP already rendered the number of days; this only refreshes it.
 */
((Drupal, once) => {
  Drupal.behaviors.moCountdown = {
    attach(context) {
      once('mo-countdown', '[data-mo-countdown]', context).forEach((el) => {
        const target = Date.parse(el.dataset.moCountdown);
        const days = el.querySelector('[data-mo-countdown-days]');
        if (Number.isNaN(target) || !days) {
          return;
        }
        const update = () => {
          const left = Math.max(0, Math.ceil((target - Date.now()) / 86400000));
          // Western digits, as rendered by PHP (also used in Morocco in Arabic).
          days.textContent = String(left);
        };
        update();
        setInterval(update, 60000);
      });
    },
  };
})(Drupal, once);
