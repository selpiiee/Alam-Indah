(() => {
    const BRANCHES = {
        malang: 'Cabang Malang',
        berau: 'Cabang Berau',
        balikpapan: 'Cabang Balikpapan',
    };
    const STORE_KEY = 'alamindah-branch';
    const FALLBACK_IMG =
        "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 4 3'%3E%3Crect width='4' height='3' fill='%23e7e1dc'/%3E%3C/svg%3E";
    const PRODUCTS = window.PRODUCTS || [];

    const rupiah = (n) => 'Rp' + Number(n).toLocaleString('id-ID');

    function getBranch() {
        try {
            const saved = localStorage.getItem(STORE_KEY);
            if (BRANCHES[saved]) return saved;
        } catch (e) { /* storage diblokir: pakai default */ }
        return 'malang';
    }

    function setBranch(branch) {
        if (!BRANCHES[branch]) return;
        try { localStorage.setItem(STORE_KEY, branch); } catch (e) { /* abaikan */ }
        document.dispatchEvent(new CustomEvent('branchchange', { detail: { branch } }));
    }

    // Teks harga di kartu: "Mulai Rp.../unit" / harga tunggal / hubungi kami
    function priceLabel(product, branch) {
        const cfg = product.branches[branch];
        const priced = cfg ? cfg.variants.filter((v) => v.price != null) : [];
        if (!priced.length) return 'Hubungi kami untuk harga';
        const min = Math.min(...priced.map((v) => v.price));
        const text = rupiah(min) + '/' + cfg.unit;
        return priced.length > 1 ? 'Mulai ' + text : text;
    }

    // ---------- Modal (dibuat lewat JS supaya sama di semua halaman) ----------
    const MODAL_HTML = `
    <div class="modal fade catalog-modal" id="catalogModal" tabindex="-1"
         aria-labelledby="catalogModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title" id="catalogModalTitle">Produk</h2>
                    <button type="button" class="catalog-modal-close" data-bs-dismiss="modal" aria-label="Tutup">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="row g-4 align-items-center">
                        <div class="col-md-6">
                            <img class="catalog-modal-image" id="catalogModalImage" src="" alt="">
                        </div>
                        <div class="col-md-6">
                            <section class="catalog-modal-detail">
                                <h3>Deskripsi Batu</h3>
                                <p id="catalogModalDescription"></p>
                            </section>
                            <section class="catalog-modal-detail">
                                <h3>Saran Pemakaian</h3>
                                <p id="catalogModalUse"></p>
                            </section>
                            <section class="catalog-modal-detail">
                                <h3>Cabang</h3>
                                <select class="catalog-modal-branch" id="catalogModalBranch" aria-label="Pilih cabang"></select>
                            </section>
                            <section class="catalog-modal-detail" id="catalogModalVariantBox">
                                <h3 id="catalogModalVariantLabel">Pilih Ukuran</h3>
                                <div class="catalog-size-list" id="catalogModalSizes"></div>
                            </section>
                            <section class="catalog-modal-detail catalog-modal-price">
                                <h3>Harga</h3>
                                <p id="catalogModalPrice"></p>
                            </section>
                            <a class="catalog-order-btn" id="catalogOrderLink" href="mailto:girimulyamalang@gmail.com">
                                Pesan Sekarang <span aria-hidden="true">↗</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>`;

    let modal = null;
    let els = null;
    const state = { product: null, branch: 'malang', variantIndex: 0 };

    function ensureModal() {
        if (modal) return;
        document.getElementById('catalogModal')?.remove(); // buang modal lama kalau masih ada
        document.body.insertAdjacentHTML('beforeend', MODAL_HTML);

        const $ = (id) => document.getElementById(id);
        els = {
            root: $('catalogModal'),
            title: $('catalogModalTitle'),
            image: $('catalogModalImage'),
            desc: $('catalogModalDescription'),
            use: $('catalogModalUse'),
            branch: $('catalogModalBranch'),
            variantBox: $('catalogModalVariantBox'),
            variantLabel: $('catalogModalVariantLabel'),
            sizes: $('catalogModalSizes'),
            price: $('catalogModalPrice'),
            order: $('catalogOrderLink'),
        };

        els.branch.innerHTML = Object.entries(BRANCHES)
            .map(([value, label]) => `<option value="${value}">${label}</option>`)
            .join('');

        els.branch.addEventListener('change', () => {
            state.branch = els.branch.value;
            state.variantIndex = 0;
            render();
            setBranch(state.branch);
        });

        modal = window.bootstrap.Modal.getOrCreateInstance(els.root);
    }

    function render() {
        const { product: p, branch } = state;
        const cfg = p.branches[branch];
        const variants = cfg ? cfg.variants : [];
        const variant = variants[state.variantIndex];

        els.title.textContent = p.name;
        els.image.src = (variant && variant.image) || p.image || FALLBACK_IMG;
        els.image.alt = p.name;
        els.desc.textContent = p.description;
        els.use.textContent = p.use || 'Hubungi kami untuk saran pemakaian produk ini.';
        els.branch.value = branch;

        // Pilihan ukuran / warna / jenis
        els.variantLabel.textContent = 'Pilih ' + (p.variantLabel || 'Ukuran');
        els.variantBox.classList.toggle('d-none', variants.length === 0);
        els.sizes.replaceChildren(
            ...variants.map((v, i) => {
                const chip = document.createElement('button');
                chip.type = 'button';
                chip.className = 'catalog-size-chip' + (i === state.variantIndex ? ' active' : '');
                chip.textContent = v.name;
                chip.addEventListener('click', () => {
                    state.variantIndex = i;
                    render();
                    els.sizes.children[i]?.focus();
                });
                return chip;
            })
        );

        // Harga + tombol pesan
        const branchName = BRANCHES[branch];
        if (!cfg) {
            els.price.textContent = `Produk ini belum tersedia di ${branchName}.`;
            els.order.classList.add('d-none');
            return;
        }

        els.price.textContent = variant && variant.price != null
            ? rupiah(variant.price) + '/' + cfg.unit
            : 'Hubungi kami untuk informasi harga';

        const lines = ['Halo, saya ingin memesan:', `- Produk: ${p.name}`];
        if (variant) lines.push(`- ${p.variantLabel || 'Ukuran'}: ${variant.name}`);
        lines.push(`- ${branchName}`);
        els.order.href =
            'mailto:alam@gmail.com' +
            `?subject=${encodeURIComponent(`Pesan ${p.name} - Alam Indah`)}` +
            `&body=${encodeURIComponent(lines.join('\n'))}`;
        els.order.classList.remove('d-none');
    }

    function openProduct(id, options = {}) {
        const product = PRODUCTS.find((p) => p.id === id);
        if (!product || !window.bootstrap?.Modal) return;
        ensureModal();

        // Kalau produk tidak dijual di cabang tersimpan, buka di cabang pertama yang menjualnya
        let branch = options.branch || getBranch();
        if (!product.branches[branch]) branch = Object.keys(product.branches)[0];

        const variants = product.branches[branch].variants;
        const wanted = variants.findIndex((v) => v.name === options.variant);

        state.product = product;
        state.branch = branch;
        state.variantIndex = wanted >= 0 ? wanted : 0;

        render();
        modal.show();
    }

    // Kartu statis di Beranda: <article data-product="id" data-variant="opsional">
    document.querySelectorAll('[data-product]').forEach((el) => {
        el.tabIndex = 0;
        el.setAttribute('role', 'button');
        const open = () => openProduct(el.dataset.product, { variant: el.dataset.variant });
        el.addEventListener('click', open);
        el.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                open();
            }
        });
    });

    window.AlamIndah = { BRANCHES, FALLBACK_IMG, getBranch, setBranch, priceLabel, openProduct };
})();