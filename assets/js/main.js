// Mobile menu toggle
const burger = document.getElementById('burger');
const nav = document.getElementById('nav');
if (burger && nav) {
  burger.addEventListener('click', () => {
    const open = nav.classList.toggle('open');
    burger.setAttribute('aria-expanded', String(open));
  });
}

// Simple form guard
for (const form of document.querySelectorAll('form')) {
  form.addEventListener('submit', (e) => {
    const email = form.querySelector('input[type="email"]');
    if (email && !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email.value)) {
      e.preventDefault();
      alert('Please enter a valid email address.');
    }
  });
}


// Prefill contact form from query params (?item=&message=)
(function() {
  const params = new URLSearchParams(window.location.search);
  const item = params.get('item');
  const message = params.get('message');
  const itemSelect = document.getElementById('item-select');
  if (item && itemSelect) {
    // Try exact match, else add as custom option
    let matched = false;
    for (const opt of itemSelect.options) {
      if (opt.text.toLowerCase() === item.toLowerCase()) { opt.selected = true; matched = true; break; }
    }
    if (!matched) {
      const opt = document.createElement('option');
      opt.textContent = item;
      opt.selected = true;
      itemSelect.appendChild(opt);
    }
  }
  if (message) {
    const ta = document.querySelector('form textarea[name="message"]');
    if (ta) ta.value = message;
  }
})();