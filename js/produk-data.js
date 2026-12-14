// Sumber data tunggal: dipakai halaman Produk dan popup di Beranda.
window.PRODUCTS = (() => {
    const cfg = (unit, variants) => ({ unit, variants });
    const sizes = (list) => list.map(([name, price]) => ({ name, price }));
    const mb = (c) => ({ malang: c, berau: c });
    const all = (c) => ({ malang: c, berau: c, balikpapan: c });

    // Satuan belum dikonfirmasi untuk paras & marmo: sementara m²
    const paras = cfg('m²', sizes([
        ['10 x 20 cm', 80000], ['15 x 30 cm', 90000], ['20 x 40 cm', 100000],
    ]));

    const koral = cfg('sak 10 kg', [
        { name: 'Pancawarna', price: 23000, image: 'img/produk/koral/Pancawarna.jpg' },
        { name: 'Hijau Grafir', price: 28000, image: 'img/produk/koral/Hijau-Grafir.jpg' },
        { name: 'Putih Italy', price: 50000, image: 'img/produk/koral/Putih-Italy(impor).jpg' },
        { name: 'Putih Molen', price: 28000, image: 'img/produk/koral/Putih-Molen-Pecah.jpg' },
        { name: 'Hitam Sumbawa', price: 35000, image: 'img/produk/koral/Hitam-Sumbawa.jpg' },
        { name: 'Hitam Bali', price: 35000, image: 'img/produk/koral/Hitam-Bali.jpg' },
    ]);

    const hubungi = cfg('m²', []); // belum ada harga -> "Hubungi kami"

    return [
        {
            id: 'paras-rta', name: 'Paras RTA', category: 'paras', variantLabel: 'Ukuran',
            image: 'img/produk/catalog/paras-RTA.png',
            description: 'Batu paras krem hangat berpermukaan kasar alami, cocok untuk fasad dan aksen.',
            use: 'Untuk fasad dan dinding interior dengan nuansa batu paras yang alami.',
            branches: mb(paras),
        },
        {
            id: 'koral', name: 'Koral', category: 'koral', variantLabel: 'Warna',
            image: 'img/produk/koral/Pancawarna.jpg',
            description: 'Koral dalam berbagai warna alami yang memberi aksen hidup pada area dekoratif.',
            use: 'Cocok untuk taman, pot tanaman, area kering, dan dekorasi.',
            branches: mb(koral), // TODO: koral Balikpapan (tabel di PDF berantakan)
        },
        {
            id: 'paras-rtm', name: 'Paras RTM', category: 'paras', variantLabel: 'Ukuran',
            image: 'img/produk/catalog/Paras-RTM-1.jpeg',
            description: 'Batu paras bertekstur alami dalam beberapa pilihan ukuran.',
            use: 'Untuk fasad dan dinding interior dengan nuansa batu paras yang alami.',
            branches: mb(paras),
        },
        {
            id: 'stik-andesit-putih', name: 'Stik Andesit Putih', category: 'andesit', variantLabel: 'Ukuran',
            image: 'img/produk/catalog/Marmo-Putih.jpeg',
            description: 'Batu marmo putih bersih untuk tampilan terang dan elegan.',
            use: 'Untuk aksen dinding dan area dekoratif.',
            branches: mb(cfg('m²', sizes([['3 x 30 cm', 225000]]))),
        },
        {
            id: 'marmo-hitam', name: 'Marmo Hitam', category: 'marmo', variantLabel: 'Ukuran',
            image: 'img/produk/catalog/marmo-hitam.png',
            description: 'Batu hitam pekat yang elegan dan tegas, pas untuk dinding aksen mewah.',
            use: 'Untuk aksen dinding dengan tampilan gelap yang elegan dan tegas.',
            branches: mb(cfg('m²', sizes([['20 x 40 cm', 175000]]))),
        },
        {
            id: 'stik-andesit-merah', name: 'Stik Andesit Merah', category: 'andesit', variantLabel: 'Ukuran',
            image: 'img/produk/catalog/stik-andesit-merah.jpeg',
            description: 'Batu alam stik merah, kuat, dan elegan.',
            use: 'Untuk aksen dinding dan area dekoratif.',
            branches: mb(cfg('m²', sizes([['3 x 30 cm', 275000]]))),
        },
        {
            id: 'lempeng-hitam', name: 'Lempeng Hitam', category: 'lempeng', variantLabel: 'Satuan',
            image: 'img/produk/catalog/lempeng.png',
            description: 'Lempengan batu alam hitam dengan tekstur dan corak yang khas.',
            use: 'Untuk jalur taman, pijakan, dinding, atau area luar ruang.',
            branches: mb(cfg('m', [{ name: 'Per meter', price: 35000 }])),
        },
        {
            id: 'mozaik-bw', name: 'Mozaik Hitam Putih', category: 'mozaik', variantLabel: 'Ukuran',
            image: 'img/produk/catalog/mozaik-bw.png',
            description: 'Kepingan batu hitam dan putih yang disusun menjadi mozaik dengan kontras tegas.',
            use: 'Untuk dinding aksen dan bidang dekoratif bernuansa modern.',
            branches: all(hubungi),
        },
        { 
            id: 'andesit-rta', name: 'Andesit RTA', category: 'andesit', variantLabel: 'Ukuran',
            image: 'img/produk/catalog/andesit-RTA.png',
            description: 'Andesit abu gelap bertekstur kasar, kuat dan tahan cuaca untuk area luar.',
            use: 'Untuk fasad dan dinding luar yang membutuhkan tekstur batu yang kuat.',
            branches: all(hubungi),
        },
        {
            id: 'coating-protex', name: 'Coating Protex', category: 'coating', variantLabel: 'Jenis',
            image: 'img/produk/catalog/Coating-protex.jpeg',
            description: 'Coating pelapis batu alam merk Protex.',
            use: 'Untuk melindungi dan memperindah permukaan batu alam.',
            branches: all(cfg('kaleng', [{ name: 'Standar', price: 60000 }])),
        },
        {
            id: 'coating-super-gloss', name: 'Coating Super Gloss', category: 'coating', variantLabel: 'Jenis',
            image: 'img/produk/catalog/Coating-super-gloss.jpeg',
            description: 'Coating pelapis batu alam merk Super Gloss.',
            use: 'Untuk melindungi dan memperindah permukaan batu alam.',
            branches: all(cfg('kaleng', [{ name: 'Standar', price: 65000 }])),
        },
    ];
})();