/**
 * BuddyCommunity — scrollable navigation affordances.
 *
 * Several tab rows (profile tabs, feed filters, directory tabs, events,
 * notifications) scroll horizontally when they don't fit. Without a hint,
 * users can't tell there are more items off-screen — this adds prev/next
 * arrow buttons plus edge fades, shown only when the row actually overflows
 * and hidden again at each end.
 *
 * Standalone classic script (no build step), mirroring theme-toggle.js. It
 * runs on DOM ready and re-checks on resize, scroll, and DOM changes (tab
 * rows are re-rendered by Alpine as data loads).
 */
(function () {
	'use strict';

	/** Rows to enhance. Any element can opt in with [data-bc-scrollnav]. */
	var SELECTORS = [
		'.bc-profile__tabs',
		'.bc-feed-tabs',
		'.bc-dir__tabs',
		'.bc-events__tabs',
		'.bc-ntabs',
		'[data-bc-scrollnav]'
	].join(',');

	/**
	 * Read labels lazily: window.bcData is localised onto the main bundle,
	 * whose inline script runs after this file loads. Resolving at enhance
	 * time (DOM ready) means translations are actually picked up.
	 */
	function label(key, fallback) {
		var i18n = (window.bcData && window.bcData.i18n) || {};
		return i18n[key] || fallback;
	}

	function makeButton(dir, labelText) {
		var b = document.createElement('button');
		b.type = 'button';
		b.className = 'bc-scroller__btn bc-scroller__btn--' + dir;
		b.setAttribute('aria-label', labelText);
		b.setAttribute('tabindex', '-1'); // keyboard users have arrow keys / tab order already
		b.innerHTML = dir === 'prev'
			? '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>'
			: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>';
		return b;
	}

	function update(scroller, nav) {
		// 1px tolerance: sub-pixel widths otherwise leave a phantom arrow.
		var maxScroll = nav.scrollWidth - nav.clientWidth;
		var overflows = maxScroll > 1;

		scroller.classList.toggle('is-scrollable', overflows);
		scroller.classList.toggle('at-start', nav.scrollLeft <= 1);
		scroller.classList.toggle('at-end', nav.scrollLeft >= maxScroll - 1);
	}

	function scrollBy(nav, dir) {
		// Move ~70% of the visible width so context is retained.
		var step = Math.max(120, Math.round(nav.clientWidth * 0.7));
		nav.scrollBy({ left: dir === 'next' ? step : -step, behavior: 'smooth' });
	}

	function enhance(nav) {
		if (!nav || nav.dataset.bcScrollReady === '1') {
			return;
		}
		nav.dataset.bcScrollReady = '1';

		// Wrap the row so the arrows can sit at its edges. The node itself is
		// moved (not recreated), so Alpine bindings inside it stay intact.
		var scroller = document.createElement('div');
		scroller.className = 'bc-scroller';
		nav.parentNode.insertBefore(scroller, nav);
		scroller.appendChild(nav);

		// Order matters: the arrows are flex siblings in their own gutters
		// (prev | row | next), not overlays — overlaying hid the first/last tab.
		var prev = makeButton('prev', label('scrollPrev', 'Scroll left'));
		var next = makeButton('next', label('scrollNext', 'Scroll right'));
		scroller.insertBefore(prev, nav);
		scroller.appendChild(next);

		prev.addEventListener('click', function () { scrollBy(nav, 'prev'); });
		next.addEventListener('click', function () { scrollBy(nav, 'next'); });

		var tick = function () { update(scroller, nav); };
		nav.addEventListener('scroll', tick, { passive: true });
		window.addEventListener('resize', tick);

		// Tab rows are often filled in by Alpine after data loads; re-measure
		// whenever the row's children change.
		if (window.MutationObserver) {
			new MutationObserver(tick).observe(nav, { childList: true, subtree: true });
		}

		// Bring the active tab into view on load (e.g. deep link to a tab
		// that sits off-screen).
		var active = nav.querySelector('.is-active, .bc-profile__tab--active, .bc-filter-tab--active, [aria-selected="true"]');
		if (active && typeof active.scrollIntoView === 'function') {
			active.scrollIntoView({ block: 'nearest', inline: 'nearest' });
		}

		tick();
	}

	function init() {
		document.querySelectorAll(SELECTORS).forEach(enhance);
	}

	if (document.readyState !== 'loading') {
		init();
	} else {
		document.addEventListener('DOMContentLoaded', init);
	}

	// Rows can also appear later (tab panels, modals, Alpine templates).
	if (window.MutationObserver) {
		new MutationObserver(function () { init(); })
			.observe(document.documentElement, { childList: true, subtree: true });
	}
})();
