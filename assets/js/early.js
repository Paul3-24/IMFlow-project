/* Runs before first paint to restore the collapsed sidebar without a flash. */
try {
  if (window.innerWidth >= 992 && localStorage.getItem('imflow.sb') === 'collapsed') {
    document.body.classList.add('sb-collapsed');
  }
} catch (e) { /* storage unavailable */ }
