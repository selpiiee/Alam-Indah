(() => {
    const A = window.AlamIndah;
    const PRODUCTS = window.PRODUCTS || [];

    const grid = document.getElementById('catalogGrid');
    const searchInput = document.getElementById('catalogSearch');
    const branchSelect = document.getElementById('catalogBranch');
    const categorySelect = document.getElementById('catalogCategory');
    const emptyMessage = document.getElementById('catalogEmpty');
    const pagination = document.getElementById('catalogPagination');
    const paginationList = pagination?.querySelector('.pagination');

    if (!A || !grid) return;

    const PAGE_SIZE = 9;
    let currentPage = 1;

    branchSelect.value = A.getBranch();

    function getFiltered() {
        const query = searchInput.value.trim().toLocaleLowerCase('id');
        const branch = branchSelect.value;
        const category = categorySelect.value;

        return PRODUCTS.filter((p) => {
            const cfg = p.branches[branch];
            if (!cfg) return false; // tidak dijual di cabang ini
            if (category !== 'all' && p.category !== category) return false;
            if (!query) return true;

            const haystack = [p.name, p.description, ...cfg.variants.map((v) => v.name)]
                .join(' ')
                .toLocaleLowerCase('id');
            return haystack.includes(query);
        });
    }

    function createCard(product, branch) {
        const card = document.createElement('button');
        card.type = 'button';
        card.className = 'catalog-card';
        card.dataset.id = product.id;

        const img = document.createElement('img');
        img.src = product.image || A.FALLBACK_IMG;
        img.alt = product.name;
        img.loading = 'lazy';

        const copy = document.createElement('span');
        copy.className = 'catalog-card-copy';

        const name = document.createElement('strong');
        name.textContent = product.name;
        const desc = document.createElement('span');
        desc.textContent = product.description;
        const price = document.createElement('b');
        price.textContent = A.priceLabel(product, branch);

        copy.append(name, desc, price);
        card.append(img, copy);
        return card;
    }

    function renderPagination(pageCount) {
        if (!pagination || !paginationList) return;

        paginationList.replaceChildren();
        pagination.classList.toggle('d-none', pageCount <= 1);
        if (pageCount <= 1) return;

        function addButton(label, page, options = {}) {
            const item = document.createElement('li');
            item.className = 'page-item';
            if (options.active) item.classList.add('active');
            if (options.disabled) item.classList.add('disabled');

            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'page-link';
            button.textContent = label;
            button.disabled = Boolean(options.disabled);
            if (options.active) button.setAttribute('aria-current', 'page');

            button.addEventListener('click', () => {
                currentPage = page;
                render();
                document.getElementById('produk-list')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });

            item.append(button);
            paginationList.append(item);
        }

        function addEllipsis() {
            const item = document.createElement('li');
            item.className = 'page-item pagination-ellipsis';
            item.innerHTML = '<span class="page-link">...</span>';
            paginationList.append(item);
        }

        addButton('‹ Prev', Math.max(1, currentPage - 1), { disabled: currentPage === 1 });

        let pages;
        if (pageCount <= 5) {
            pages = Array.from({ length: pageCount }, (_, i) => i + 1);
        } else if (currentPage <= 3) {
            pages = [1, 2, 3, '...', pageCount];
        } else if (currentPage >= pageCount - 2) {
            pages = [1, '...', pageCount - 2, pageCount - 1, pageCount];
        } else {
            pages = [1, '...', currentPage - 1, currentPage, currentPage + 1, '...', pageCount];
        }

        pages.forEach((page) =>
            page === '...' ? addEllipsis() : addButton(String(page), page, { active: page === currentPage })
        );

        addButton('Next ›', Math.min(pageCount, currentPage + 1), { disabled: currentPage === pageCount });
    }

    function render() {
        const branch = branchSelect.value;
        const list = getFiltered();
        const pageCount = Math.max(1, Math.ceil(list.length / PAGE_SIZE));
        currentPage = Math.min(currentPage, pageCount);

        const start = (currentPage - 1) * PAGE_SIZE;
        grid.replaceChildren(...list.slice(start, start + PAGE_SIZE).map((p) => createCard(p, branch)));

        emptyMessage?.classList.toggle('d-none', list.length > 0);
        renderPagination(pageCount);
    }

    // Klik kartu -> popup
    grid.addEventListener('click', (e) => {
        const card = e.target.closest('.catalog-card');
        if (card) A.openProduct(card.dataset.id, { branch: branchSelect.value });
    });

    searchInput.addEventListener('input', () => { currentPage = 1; render(); });
    categorySelect.addEventListener('change', () => { currentPage = 1; render(); });
    branchSelect.addEventListener('change', () => A.setBranch(branchSelect.value));

    // Cabang berubah (dari dropdown halaman atau dari popup) -> samakan dan render ulang
    document.addEventListener('branchchange', (e) => {
        branchSelect.value = e.detail.branch;
        currentPage = 1;
        render();
    });

    render();
})();