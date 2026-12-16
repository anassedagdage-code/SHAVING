// SHAVING PRO — small enhancements (site works without JS too)
// Scroll-reveal animations
const io = new IntersectionObserver(entries => {
  entries.forEach(e => { if (e.isIntersecting) { e.target.classList.add('visible'); io.unobserve(e.target); } });
}, { threshold: 0.12 });
document.querySelectorAll('.reveal').forEach(el => io.observe(el));

// "Book this cut" buttons pre-select the service in the booking form
document.querySelectorAll('.book-service').forEach(btn => {
  btn.addEventListener('click', () => {
    const select = document.getElementById('serviceSelect');
    if (select) select.value = btn.dataset.id;
    document.getElementById('booking').scrollIntoView({ behavior: 'smooth' });
  });
});
