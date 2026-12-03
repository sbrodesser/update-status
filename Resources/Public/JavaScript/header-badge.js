import '@typo3/backend/element/icon-element.js';

const LINE_CLASS = 'update-status';

const ICONS = {
  info: 'status-dialog-information',
  success: 'status-dialog-ok',
  warning: 'status-dialog-warning',
  danger: 'status-dialog-error',
};

const ICON_COLORS = {
  info: 'var(--token-color-info-50, #5a9bd5)',
  success: 'var(--token-color-success-50, #2a9960)',
  warning: 'var(--token-color-warning-50, #e0a810)',
  danger: 'var(--token-color-danger-50, #d64545)',
};

/**
 * Infos with a state get a status icon in front instead of a text color, which is hard to read in the header.
 * Since TYPO3 v14 the status icons are monochrome (currentColor) and would take the header text color, so they are
 * colored explicitly with a medium lightness that is readable on dark and light headers.
 */
function createItem(badge) {
  const item = document.createElement('span');
  item.textContent = badge.text;
  item.style.marginInlineStart = '1em';
  if (ICONS[badge.state]) {
    const icon = document.createElement('typo3-backend-icon');
    icon.setAttribute('identifier', ICONS[badge.state]);
    icon.setAttribute('size', 'small');
    icon.setAttribute('aria-hidden', 'true');
    icon.style.setProperty('--icon-color-primary', ICON_COLORS[badge.state]);
    Object.assign(icon.style, {
      marginInlineEnd: '.25em',
      verticalAlign: 'text-bottom',
    });
    item.prepend(icon);
  }
  return item;
}

/**
 * The core renders the version as block element, so it is moved into an inline context together with the infos.
 */
function render(badges) {
  const version = document.querySelector('.t3js-scaffold-header .topbar-site-version');
  if (!version || version.parentElement.classList.contains(LINE_CLASS)) {
    return;
  }
  const line = document.createElement('span');
  line.className = LINE_CLASS;
  Object.assign(line.style, {
    display: 'block',
    overflow: 'hidden',
    textOverflow: 'ellipsis',
    whiteSpace: 'nowrap',
  });
  version.before(line);
  version.style.display = 'inline';
  line.append(version, ...badges.map(createItem));
}

/**
 * The top bar is replaced via AJAX (e.g. after changing user settings), so the infos are added again on changes.
 */
export default function ({ badges }) {
  render(badges);
  const header = document.querySelector('.t3js-scaffold-header');
  if (header) {
    new MutationObserver(() => render(badges)).observe(header, { childList: true, subtree: true });
  }
}
