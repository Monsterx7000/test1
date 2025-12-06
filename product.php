<?php
// product.php
// صفحة عرض منتج واحد بناء على ?id= من الرابط
// مثال: product.php?id=15&slug=اسم-المنتج

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>عرض المنتج</title>

    <!-- Favicon ديناميكي (يتم تحديثه من إعدادات المتجر إن وُجد) -->
    <link id="dynamicFavicon" rel="icon" type="image/png" href="favicon.png">

    <!-- ملف التنسيق الخاص بصفحة المنتج (الكود الذي أرسلته في product.css) -->
    <link rel="stylesheet" href="product.css">
</head>
<body>

<div class="container">
    <a href="index.html" class="back-link">
        <span>←</span><span>العودة إلى جميع المنتجات</span>
    </a>

    <header>
        <div class="store-brand">
            <div class="store-logo" id="storeLogoWrapper">
                <img id="storeLogo" src="" alt="شعار المتجر">
            </div>
            <div class="store-text">
                <h1 id="storeName">متجري الإلكتروني</h1>
                <p id="storeDescription">عرض تفاصيل المنتج</p>
            </div>
        </div>
    </header>

    <div id="status" class="status-msg" style="display:none;"></div>

    <div id="productSection" style="display:none;">
        <div class="product-wrapper">
            <!-- الصور/الفيديو -->
            <div class="product-card">
                <div class="product-image">
                    <div id="badgeNew" class="badge-new" style="display:none;">جديد</div>
                    <div id="badgeOffer" class="badge-offer" style="display:none;">عرض</div>

                    <div id="mediaWrapper"></div>
                </div>
            </div>

            <!-- المعلومات -->
            <div class="product-details-card">
                <div class="product-category" id="productCategory">قسم المنتج</div>
                <div class="product-name" id="productName">اسم المنتج</div>
                <div class="product-price" id="productPrice"></div>
                <div class="product-description" id="productDescription"></div>
                <div class="product-meta" id="productMeta"></div>

                <div class="product-actions">
                    <!-- زر السلة الجديد -->
                    <button class="cart-btn" onclick="addToCart()">
                        <span>🛒</span>
                        <span>إضافة للسلة</span>
                    </button>

                    <button class="whatsapp-btn" onclick="contactWhatsApp()">
                        <span>💬</span>
                        <span>تواصل عبر واتساب</span>
                    </button>
                    <button class="share-btn" onclick="shareProduct()">
                        <span>🔗</span>
                        <span>مشاركة المنتج</span>
                    </button>
                </div>

                <div class="note">
                    يمكنك مشاركة هذا الرابط مع الآخرين لفتح نفس صفحة المنتج مباشرة.
                </div>
            </div>
        </div>
    </div>
</div>

<!-- زر السلة العائم -->
<div id="floatingCart" class="floating-cart" style="display:none;" onclick="goToCart()">
    <span class="floating-cart-icon">🛒</span>
    <span class="floating-cart-text">السلة</span>
    <span class="floating-cart-count" id="floatingCartCount">0</span>
</div>

<!-- لايت بوكس -->
<div class="lightbox" id="lightbox">
    <div class="lightbox-content-wrapper">
        <button class="lightbox-close" onclick="closeLightbox()">✕</button>
        <button class="lightbox-arrow prev" onclick="lightboxPrev()">‹</button>
        <button class="lightbox-arrow next" onclick="lightboxNext()">›</button>
        <div class="lightbox-content" id="lightboxContent"></div>
    </div>
</div>

<script>
    // رقم المنتج من PHP
    const productId = <?php echo json_encode($id); ?>;

    let whatsappNum = '';
    let currentProduct = null;
    let currentIndex = 0;

    let lightboxMedia = [];
    let lightboxIndex = 0;

    // مفتاح السلة في localStorage (نفس المستخدم في index.html)
    const CART_KEY = 'shop_cart';

    document.addEventListener('DOMContentLoaded', () => {
        loadSettings();
        loadProduct();
        updateFloatingCart(); // إظهار عداد السلة من البداية

        // تسجيل زيارة صفحة المنتج في جدول visits
        logVisit('product.php?id=' + productId);
    });

    async function loadSettings() {
        try {
            const res = await fetch('settings_api.php?action=get');
            const data = await res.json();

            if (data.success && data.settings) {
                const s = data.settings;
                const storeName  = s.storeName        || 'متجري الإلكتروني';
                const storeDesc  = s.storeDescription || 'عرض تفاصيل المنتج';
                const logoUrl    = s.logoUrl          || s.storeLogoUrl || ''; // دعم اسمين محتملين
                const faviconUrl = s.faviconUrl       || '';

                whatsappNum = s.whatsappNum || '';

                document.getElementById('storeName').textContent        = storeName;
                document.getElementById('storeDescription').textContent = storeDesc;

                // تطبيق الشعار إن وُجد
                const logoImg    = document.getElementById('storeLogo');
                const logoWrap   = document.getElementById('storeLogoWrapper');
                if (logoUrl && logoImg && logoWrap) {
                    logoImg.src = logoUrl;
                    logoWrap.style.display = 'block';
                }

                // تحديث favicon ديناميكياً إن وُجد رابط
                if (faviconUrl) {
                    const favEl = document.getElementById('dynamicFavicon');
                    if (favEl) {
                        favEl.href = faviconUrl;
                    }
                }
            }
        } catch (e) {
            console.warn('تعذر تحميل الإعدادات', e);
        }
    }

    async function loadProduct() {
        const status = document.getElementById('status');
        const productSection = document.getElementById('productSection');

        if (!productId || productId <= 0) {
            status.style.display = 'block';
            status.innerHTML = 'رابط المنتج غير صحيح.<small>تأكد أن الرابط يحتوي على id صحيح مثل: ?id=15</small>';
            productSection.style.display = 'none';
            return;
        }

        status.style.display = 'block';
        status.textContent = 'جاري تحميل المنتج...';

        try {
            const res = await fetch('products_api.php?action=list');
            const data = await res.json();

            if (!data.success || !Array.isArray(data.products)) {
                status.innerHTML = 'تعذر تحميل بيانات المنتجات من الخادم.<small>تأكد أن ملف products_api.php يعمل بشكل صحيح.</small>';
                return;
            }

            const products = data.products.map(p => ({
                id: parseInt(p.id),
                name: p.name,
                category: p.category,
                description: p.description || '',
                price: p.price || '',
                media: Array.isArray(p.media)
                    ? p.media.map(m => ({ type: m.type, data: m.data }))
                    : [],
                createdAt: p.created_at || p.createdAt || null,
                hidden: p.hidden === 1 || p.hidden === '1' || p.hidden === true,
                offer:
                    p.offer === 1 || p.offer === '1' || p.offer === true ||
                    p.on_sale === 1 || p.on_sale === '1' || p.on_sale === true,
                // عدد الزيارات (لو موجود في JSON)
                views: (typeof p.views !== 'undefined' && p.views !== null)
                    ? parseInt(p.views)
                    : 0
            }));

            const product = products.find(p => p.id === productId);

            if (!product) {
                status.innerHTML = 'لم يتم العثور على هذا المنتج.<small>ربما تم حذفه أو لم يعد موجوداً في قاعدة البيانات.</small>';
                return;
            }

            // لو أردت أن يظهر المنتج المخفي أيضاً، احذف هذا الشرط بالكامل
            if (product.hidden) {
                status.innerHTML = 'هذا المنتج غير متاح حالياً للعرض.<small>تم إخفاؤه من قبل مدير المتجر.</small>';
                return;
            }

            currentProduct = product;
            currentIndex = 0;

            status.style.display = 'none';
            productSection.style.display = 'block';

            fillProductDetails(product);
            buildGallery(product);

            // تسجيل مشاهدة هذا المنتج في قاعدة البيانات
            // ملاحظة: events_api.php?action=product_view يجب أن يزيد عداد views في جدول المنتجات
            trackProductView(product.id);

            const fullTitle =
                (product.name ? product.name + ' | ' : '') +
                document.getElementById('storeName').textContent;
            document.title = fullTitle;

        } catch (e) {
            console.error(e);
            status.innerHTML = 'حدث خطأ أثناء تحميل المنتج.<small>' + e.message + '</small>';
        }
    }

    function getProductDate(p) {
        const raw = p.createdAt || p.created_at;
        if (!raw) return null;
        let dt;
        if (typeof raw === 'string') {
            const normalized = raw.includes('T') ? raw : raw.replace(' ', 'T');
            dt = new Date(normalized);
        } else {
            dt = new Date(raw);
        }
        if (isNaN(dt)) return null;
        return dt;
    }

    function isProductNew(p) {
        const dt = getProductDate(p);
        if (!dt) return false;
        const now = new Date();
        const diffMs = now - dt;
        const diffDays = diffMs / (1000 * 60 * 60 * 24);
        return diffDays < 7;
    }

    function fillProductDetails(p) {
        document.getElementById('productCategory').textContent = p.category || 'بدون قسم';
        document.getElementById('productName').textContent = p.name || 'منتج';
        document.getElementById('productPrice').textContent = p.price || '';
        document.getElementById('productDescription').textContent = p.description || '';

        const badgeNew = document.getElementById('badgeNew');
        const badgeOffer = document.getElementById('badgeOffer');

        badgeNew.style.display = isProductNew(p) ? 'block' : 'none';
        badgeOffer.style.display = p.offer ? 'block' : 'none';

        const dt = getProductDate(p);
        const metaEl = document.getElementById('productMeta');

        let metaText = '';

        if (dt) {
            const options = { year: 'numeric', month: 'long', day: 'numeric' };
            const formatted = dt.toLocaleDateString('ar-EG', options);
            metaText += 'تاريخ إضافة المنتج: ' + formatted;
        }

        if (typeof p.views === 'number' && !isNaN(p.views)) {
            if (metaText) metaText += ' • ';
            metaText += 'عدد الزيارات: ' + p.views;
        }

        metaEl.textContent = metaText;
    }

    function buildGallery(p) {
        const wrapper = document.getElementById('mediaWrapper');

        if (!p.media || !p.media.length) {
            wrapper.innerHTML = '<div class="placeholder">📦</div>';
            lightboxMedia = [];
            return;
        }

        if (currentIndex < 0) currentIndex = 0;
        if (currentIndex >= p.media.length) currentIndex = p.media.length - 1;

        const currentItem = p.media[currentIndex];

        let mainHtml = '';
        if (currentItem.type === 'youtube') {
            let videoId = '';
            const url = currentItem.data;

            if (url.indexOf('youtu.be/') !== -1) {
                videoId = url.split('youtu.be/')[1].split('?')[0];
            } else if (url.indexOf('youtube.com') !== -1) {
                const vIndex = url.indexOf('v=');
                if (vIndex !== -1) {
                    videoId = url.substring(vIndex + 2).split('&')[0];
                }
            }
            mainHtml =
                '<iframe width="100%" height="100%" src="https://www.youtube.com/embed/' +
                videoId +
                '" frameborder="0" allowfullscreen></iframe>';
        } else if (currentItem.type === 'video') {
            mainHtml = '<video controls><source src="' + currentItem.data + '"></video>';
        } else {
            mainHtml =
                '<img loading="lazy" src="' + currentItem.data + '" alt="' + (p.name || '') + '"' +
                ' onerror="this.parentElement.innerHTML=' +
                '\'&lt;div style=&quot;display:flex;align-items:center;justify-content:center;height:100%;background:#f0f0f0;color:#999;&quot;&gt;❌ فشل تحميل الصورة&lt;/div&gt;\'">' ;
        }

        const dots = p.media
            .map(
                (_, idx) =>
                    '<div class="gallery-dot ' +
                    (idx === currentIndex ? 'active' : '') +
                    '" onclick="goToSlide(' + idx + ')"></div>'
            )
            .join('');

        const thumbs = p.media
            .map((item, idx) => {
                const isActive = idx === currentIndex;
                if (item.type === 'image') {
                    return (
                        '<div class="gallery-thumb ' + (isActive ? 'active' : '') +
                        '" onclick="thumbClick(' + idx + ');">' +
                        '<img loading="lazy" src="' + item.data + '" alt="">' +
                        '</div>'
                    );
                } else if (item.type === 'video') {
                    return (
                        '<div class="gallery-thumb ' + (isActive ? 'active' : '') +
                        '" onclick="thumbClick(' + idx + ');">' +
                        '<div class="gallery-thumb-icon">🎬</div>' +
                        '</div>'
                    );
                } else {
                    return (
                        '<div class="gallery-thumb ' + (isActive ? 'active' : '') +
                        '" onclick="thumbClick(' + idx + ');">' +
                        '<div class="gallery-thumb-icon">▶️</div>' +
                        '</div>'
                    );
                }
            })
            .join('');

        wrapper.innerHTML =
            '<div class="gallery-container">' +
                '<div class="gallery-item" onclick="openLightbox(' + currentIndex + ')">' +
                    mainHtml +
                '</div>' +
                (p.media.length > 1
                    ? '<button class="gallery-nav prev" onclick="event.stopPropagation(); slideGallery(-1)">‹</button>' +
                      '<button class="gallery-nav next" onclick="event.stopPropagation(); slideGallery(1)">›</button>' +
                      '<div class="gallery-dots">' + dots + '</div>'
                    : '') +
            '</div>' +
            '<div class="gallery-thumbs">' + thumbs + '</div>';

        lightboxMedia = p.media;
    }

    function slideGallery(direction) {
        if (!currentProduct || !currentProduct.media || currentProduct.media.length <= 1) return;
        currentIndex += direction;
        if (currentIndex < 0) currentIndex = currentProduct.media.length - 1;
        if (currentIndex >= currentProduct.media.length) currentIndex = 0;
        buildGallery(currentProduct);
    }

    function goToSlide(idx) {
        currentIndex = idx;
        buildGallery(currentProduct);
    }

    function thumbClick(idx) {
        currentIndex = idx;
        buildGallery(currentProduct);
        openLightbox(idx);
    }

    // لايت بوكس
    function openLightbox(idx = 0) {
        if (!lightboxMedia.length) return;
        lightboxIndex = idx;
        updateLightboxContent();
        document.getElementById('lightbox').style.display = 'flex';
    }

    function closeLightbox() {
        document.getElementById('lightbox').style.display = 'none';
    }

    function lightboxPrev() {
        lightboxIndex--;
        if (lightboxIndex < 0) lightboxIndex = lightboxMedia.length - 1;
        updateLightboxContent();
    }

    function lightboxNext() {
        lightboxIndex++;
        if (lightboxIndex >= lightboxMedia.length) lightboxIndex = 0;
        updateLightboxContent();
    }

    function updateLightboxContent() {
        const content = document.getElementById('lightboxContent');
        const media = lightboxMedia[lightboxIndex];
        if (!media) return;

        if (media.type === 'youtube') {
            let videoId = '';
            const url = media.data;

            if (url.indexOf('youtu.be/') !== -1) {
                videoId = url.split('youtu.be/')[1].split('?')[0];
            } else if (url.indexOf('youtube.com') !== -1) {
                const vIndex = url.indexOf('v=');
                if (vIndex !== -1) {
                    videoId = url.substring(vIndex + 2).split('&')[0];
                }
            }

            content.innerHTML =
                '<iframe width="100%" height="600px" src="https://www.youtube.com/embed/' +
                videoId +
                '" frameborder="0" allowfullscreen></iframe>';
        } else if (media.type === 'video') {
            content.innerHTML =
                '<video controls autoplay style="max-width:100%;max-height:90vh;">' +
                    '<source src="' + media.data + '">' +
                '</video>';
        } else {
            content.innerHTML = '<img src="' + media.data + '" alt="عرض مكبر">';
        }
    }

    // تسجيل مشاهدة المنتج
    function trackProductView(pid) {
        if (!pid) return;
        fetch('events_api.php?action=product_view', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
            },
            body: 'product_id=' + encodeURIComponent(pid)
        }).catch(() => {});
    }

    // ==== إدارة السلة المشتركة مع index.html ====

    // تحديث زر السلة العائم بعدد العناصر
    function updateFloatingCart() {
        const wrapper = document.getElementById('floatingCart');
        const badge = document.getElementById('floatingCartCount');
        if (!wrapper || !badge) return;

        let cart = [];
        try {
            const saved = localStorage.getItem(CART_KEY);
            if (saved) {
                const parsed = JSON.parse(saved);
                if (Array.isArray(parsed)) {
                    cart = parsed;
                }
            }
        } catch (e) {
            cart = [];
        }

        // مجموع الكميات
        const totalQty = cart.reduce((sum, item) => {
            const q = item && typeof item.qty === 'number' ? item.qty : 0;
            return sum + (q > 0 ? q : 0);
        }, 0);

        if (totalQty > 0) {
            badge.textContent = totalQty;
            wrapper.style.display = 'flex';
        } else {
            wrapper.style.display = 'none';
        }
    }

    // زر "إضافة للسلة" داخل صفحة المنتج
    function addToCart() {
        if (!currentProduct) return;

        let cart = [];
        try {
            const saved = localStorage.getItem(CART_KEY);
            if (saved) {
                const parsed = JSON.parse(saved);
                if (Array.isArray(parsed)) {
                    cart = parsed
                        .filter(i => i && typeof i.productId === 'number' && typeof i.qty === 'number')
                        .map(i => ({
                            productId: i.productId,
                            qty: i.qty > 0 ? i.qty : 1
                        }));
                }
            }
        } catch (e) {
            cart = [];
        }

        // ابحث عن نفس المنتج في السلة
        const existing = cart.find(item => item.productId === currentProduct.id);
        if (existing) {
            existing.qty += 1;
        } else {
            cart.push({
                productId: currentProduct.id,
                qty: 1
            });
        }

        try {
            localStorage.setItem(CART_KEY, JSON.stringify(cart));
        } catch (e) {
            console.warn('تعذر حفظ السلة في المتصفح', e);
        }

        // حدّث زر السلة العائم
        updateFloatingCart();

        // (اختياري) تسجيل إضافة للسلة في قاعدة البيانات
        fetch('events_api.php?action=cart_add', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
            },
            body: 'product_id=' + encodeURIComponent(currentProduct.id)
        }).catch(() => {});

        alert('تمت إضافة المنتج إلى السلة 🛒');
    }

    // الذهاب إلى السلة (حالياً نعيد المستخدم للرئيسية مع هاش cart#)
    function goToCart() {
        // يمكنك ضبط هذا حسب ما عملته في index.html لفتح السلة مباشرة
        window.location.href = 'index.html#cart';
    }

    // واتساب + مشاركة
    function normalizePhone(num) {
        return String(num).replace(/[^\d]/g, '');
    }

    function contactWhatsApp() {
        if (!currentProduct) return;
        if (!whatsappNum) {
            alert('يرجى إضافة رقم الواتساب في إعدادات المتجر أولاً');
            return;
        }

        // تسجيل نقرة واتساب في قاعدة البيانات
        fetch('events_api.php?action=whatsapp_click', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
            },
            body: 'product_id=' + encodeURIComponent(currentProduct.id)
        }).catch(() => {});

        const phone = normalizePhone(whatsappNum);
        if (!phone) {
            alert('رقم الواتساب غير صالح، تأكد من كتابته مثل: 9689xxxxxxx بدون + أو مسافات');
            return;
        }
        const message =
            'مرحباً، أنا مهتم بالمنتج: ' + currentProduct.name + '\n' +
            'رابط المنتج: ' + window.location.href;
        const url = 'https://api.whatsapp.com/send?phone=' + phone +
            '&text=' + encodeURIComponent(message);
        window.location.href = url;
    }

    function shareProduct() {
        if (!currentProduct) return;

        const url = window.location.href;
        const text =
            'منتج: ' + currentProduct.name + '\n' +
            (currentProduct.category ? 'القسم: ' + currentProduct.category + '\n' : '') +
            (currentProduct.price ? 'السعر: ' + currentProduct.price + '\n' : '') +
            'رابط المنتج: ' + url;

        if (navigator.share) {
            navigator.share({ title: currentProduct.name, text: text, url: url }).catch(() => {});
        } else {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text)
                    .then(() => {
                        alert('تم نسخ معلومات المنتج والرابط، يمكنك لصقها في أي مكان ✅');
                    })
                    .catch(() => {
                        window.prompt('انسخ النص التالي لمشاركته:', text);
                    });
            } else {
                window.prompt('انسخ النص التالي لمشاركته:', text);
            }
        }
    }

    // ===== تسجيل زيارات الزوار في جدول visits =====
    function logVisit(pageLabel) {
        fetch('visits_api.php?action=log', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
            },
            body: 'page=' + encodeURIComponent(pageLabel)
        }).catch(() => {
            // نتجاهل أي خطأ حتى لا يؤثر على المستخدم
        });
    }
</script>

</body>
</html>
