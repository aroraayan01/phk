// Gliding mouse-wheel scroll on the shop pages (Lenis). Touch screens keep their own scrolling,
// and people who ask their device for less motion get plain scrolling.
import Lenis from './vendor/lenis.mjs'

let lenis = null

export function smooth() {
  if (lenis || matchMedia('(prefers-reduced-motion: reduce)').matches) return
  lenis = new Lenis({
    autoRaf: true,
    lerp: .11,
    anchors: true,              // links to #shop, #niyam and so on glide too
    allowNestedScroll: true,    // the bag's list and other inner boxes still scroll on their own
    prevent: node => !!node.closest('dialog, [data-lenis-prevent]'),
  })
  // pages fill in after the script starts (the product page loads its product first), so measure again
  // the moment the page grows, or a quick first scroll would find nothing to scroll
  new ResizeObserver(() => lenis.resize()).observe(document.body)
  addEventListener('load', () => lenis.resize())
}

// Scroll to an element, gliding when smooth scroll is on.
export function goTo(el) {
  if (lenis) lenis.scrollTo(el)
  else el.scrollIntoView({ behavior: 'smooth' })
}
