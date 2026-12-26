// Filter products while typing
const search = document.querySelector('input[name="s"]');
if (search) search.addEventListener('input', () => {
  const text = search.value.toLowerCase();
  document.querySelectorAll('.card').forEach(card => {
    card.hidden = !card.querySelector('h3').textContent.toLowerCase().includes(text);
  });
});

// Confirm before cancelling an order (stock is returned and it can't be undone)
document.querySelectorAll('select[name="status"]').forEach(select => {
  select.form.addEventListener('submit', e => {
    if (select.value === 'Cancelled' && !confirm('Cancel this order?')) e.preventDefault();
  });
});

// Stop double clicks from placing an order twice
const checkout = document.querySelector('input[value="checkout"]');
if (checkout) checkout.form.addEventListener('submit', () => {
  checkout.form.querySelector('button').disabled = true;
});

// Hide messages after a few seconds
const message = document.querySelector('.msg');
if (message) setTimeout(() => message.remove(), 4000);
