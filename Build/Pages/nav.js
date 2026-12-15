// Closes the menu popover after a jump and marks the current section for screen readers
// A block, not a module: module scripts do not load from file:// when the page is opened locally
{
  const menu = document.getElementById('bar-menu');
  menu.addEventListener('click', (event) => event.target.closest('a') && menu.matches(':popover-open') && menu.hidePopover());
  // The scroll-driven marker is visual only; aria-current tells screen readers the current section
  const markCurrent = () => {
    for (const link of menu.querySelectorAll('a')) {
      if (getComputedStyle(link).anchorName === '--current') {
        link.setAttribute('aria-current', 'true');
      } else {
        link.removeAttribute('aria-current');
      }
    }
  };
  requestAnimationFrame(markCurrent);
  addEventListener('scrollend', markCurrent);
}
