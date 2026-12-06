document.addEventListener('DOMContentLoaded', () => {
  const dataEl = document.getElementById('variants-data');
  const pillsWrap = document.getElementById('variant-pills');
  if (!dataEl || !pillsWrap) {
    return;
  }

  let variants = [];
  try {
    variants = JSON.parse(dataEl.textContent || '[]');
  } catch (_) {
    return;
  }

  const byId = new Map(variants.map((v) => [Number(v.id), v]));
  const priceEl = document.getElementById('variant-price');
  const skuEl = document.getElementById('variant-sku');
  const stockEl = document.getElementById('variant-stock');
  const qtyInput = document.getElementById('variant-qty');
  const submitBtn = document.getElementById('add-to-cart-btn');

  const formatIDR = (num) =>
    'Rp' + Number(num || 0).toLocaleString('id-ID', { maximumFractionDigits: 0 });

  const syncVariant = (variantId) => {
    const v = byId.get(Number(variantId));
    if (!v) return;

    if (priceEl) priceEl.textContent = formatIDR(v.harga);
    if (skuEl) skuEl.textContent = v.sku;
    if (stockEl) stockEl.textContent = String(v.stok);

    pillsWrap.querySelectorAll('.variant-pill').forEach((labelEl) => {
      const radio = labelEl.querySelector('input[type="radio"]');
      labelEl.classList.toggle('active', radio && Number(radio.value) === Number(v.id));
    });

    const available = Number(v.stok) > 0;
    if (qtyInput) {
      qtyInput.disabled = !available;
      qtyInput.max = String(Math.max(1, Number(v.stok)));
      if (Number(qtyInput.value) > Number(v.stok)) {
        qtyInput.value = String(Math.max(1, Number(v.stok)));
      }
      if (Number(qtyInput.value) < 1) {
        qtyInput.value = '1';
      }
    }

    if (submitBtn) {
      submitBtn.disabled = !available;
      submitBtn.textContent = available ? 'Tambah ke Keranjang' : 'Stok Varian Habis';
    }
  };

  pillsWrap.addEventListener('change', (e) => {
    const target = e.target;
    if (target && target.matches('input[type="radio"]')) {
      syncVariant(target.value);
    }
  });
});