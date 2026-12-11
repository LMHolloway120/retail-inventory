'use strict';
const quantities = document.querySelectorAll('.sale-quantity');
function updateTotal() {
  let cents = 0;
  quantities.forEach(input => {
    const qty = Number(input.value);
    const [whole, fraction = ''] = input.dataset.price.split('.');
    const price = Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
    if (Number.isSafeInteger(qty) && qty >= 0) cents += qty * price;
  });
  document.getElementById('checkout-total').textContent =
    (cents / 100).toLocaleString('en-US', { style: 'currency', currency: 'USD' });
}
quantities.forEach(input => input.addEventListener('input', updateTotal));
updateTotal();
