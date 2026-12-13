NAME = "Sameer Memon"
TITLE = "Web & IT Specialist  |  WordPress Developer  |  SEO"
import json, os
_local = os.path.join(os.path.dirname(__file__), "contact.local.json")
# Real contact details live in a git-ignored file so they never reach the public repo.
CONTACT = json.load(open(_local)) if os.environ.get("CV_PRIVATE") and os.path.exists(_local) else \
    ["Karachi, Pakistan · Remote", "[email]", "[phone]", "linkedin.com/in/sameer-memon-seo"]

SUMMARY = ("Web & IT Specialist at Darul Uloom Al Madania, Buffalo, NY, with 3 years building and running websites for "
           "Islamic institutions in the USA and Canada. I develop custom WordPress themes, improve search visibility with "
           "technical SEO, design print and social media graphics, and support staff with day-to-day IT. "
           "Almost 6 years in accounting give me a strong eye for detail, reporting, and sales tax compliance. "
           "Dars-e-Nizami graduate and Hafiz of the Quran — I understand the mission and values of the institutions I serve.")

SKILLS = [
 ("Web Development", "WordPress, Elementor, Hello Elementor child themes, PHP 8.3, HTML5, CSS3, JavaScript, WP-CLI, BigCommerce"),
 ("SEO", "Technical SEO, Schema.org (JSON-LD), Yoast SEO, Local SEO, Google Business Profile, catalog SEO at scale"),
 ("Performance & Security", "WebP / <picture> images, Content Security Policy (CSP nonce), responsive design, page speed"),
 ("Design", "Adobe Photoshop, Adobe Illustrator, InPage (Urdu) — flyers, posters, banners, social media graphics, mockups"),
 ("IT Support", "Email and account setup, software, devices, staff help desk"),
 ("Finance", "Bookkeeping, account reconciliation, NY sales tax (TaxJar, ST-100), bulk CSV data work"),
]

EXPERIENCE = [
 ("Web & IT Specialist", "Darul Uloom Al Madania — Buffalo, NY (Remote)", "Oct 2025 – Present", "Full-time", [
   "Lead all web, design, and IT work for an Islamic seminary serving families in Buffalo and Ontario",
   "Deliver websites for partner institutions: Seminary of Sacred Knowledge and Noor Almadinah Academy (Ontario, Canada)",
   "Manage and improve madania.org and the seminary's learning platform pages",
   "Grow search visibility with technical SEO, Schema markup, and local SEO",
   "Design flyers, posters, event banners, and social media graphics for programs and events",
   "Provide IT support to staff: email, accounts, software, and devices",
 ]),
 ("WordPress Developer", "Darul Uloom Al Madania — Buffalo, NY (Remote)", "Dec 2023 – Oct 2025", "Part-time", [
   "Built and maintained madania.org on a custom Hello Elementor child theme (madania-theme) in PHP",
   "Set up Yoast SEO and Schema.org structured data; added Content Security Policy and WebP images",
   "Built 20+ pages on the Madania learning platform (campuses, admissions, admission form, Darul Ifta, Ifta course) "
   "inside strict platform limits — scoped CSS, no page wrappers, minimal JavaScript",
   "Designed a homepage redesign concept with a campus aerial photo and clear calls to action — well received by the seminary team",
 ]),
 ("Accountant", "A.R.E Builders and Developers — Karachi, Pakistan", "Mar 2021 – Dec 2026", "Full-time", [
   "Managed bookkeeping, account reconciliation, vendor payments, and site expense tracking for a construction company",
   "Prepared monthly financial reports for management",
   "Held this role alongside the full-time remote Madania role from Oct 2025 until Dec 2026",
 ]),
]

PROJECTS = [
 ("madania.org — Custom WordPress Theme", "Darul Uloom Al Madania, Buffalo, NY",
  "Custom Hello Elementor child theme; Yoast SEO; Schema.org JSON-LD; Content Security Policy; WebP images; structured release process with versioned fixes."),
 ("Madania Learning Platform Pages", "madania.ad-din.site",
  "20+ responsive pages for campuses, admissions, Darul Ifta, and courses, built as body-only HTML with scoped CSS in the seminary's teal, gold, navy, and cream palette."),
 ("Seminary of Sacred Knowledge — seminaryofsk.com", "Amherstburg, Ontario, Canada · via Darul Uloom Al Madania",
  "Live WordPress site on a modular Hello Elementor child theme (template partials, JS modules), newsletter system, CSP nonce, Schema.org JSON-LD, Yoast SEO, and WebP <picture> images."),
 ("Noor Almadinah Academy — nooralmadinah.com", "Ontario, Canada · via Darul Uloom Al Madania",
  "Live, fully responsive website for an Islamic evening academy, with clear enrollment and donation calls to action, programs, and prayer times pages."),
 ("Islamic Book Center — islamicbookcenter.org", "BigCommerce store, 5,100+ products",
  "Catalog SEO and transliteration corrections at scale using bulk CSV workflows; NY sales tax reconciliation (TaxJar) and ST-100 filing support."),
 ("eAlim — ealim.org", "Online Alimiyyah program",
  "Course landing page for a two-year online Islamic studies program affiliated with Darul Uloom Al Madania."),
]

EDUCATION = [
 ("Dars-e-Nizami — Shahadat al-Alamiyyah", "Jamia Uloom-ul-Islamia, Binori Town, Karachi · 2012"),
 ("Master's in Arabic & Islamiyat (HEC Pakistan), Grade A", "Higher Education Commission of Pakistan · 2010 – 2012"),
 ("Specialization in Fiqh", "Maryam Masjid, Karachi · 2012 – 2013"),
 ("Hifz-ul-Quran", "Wifaq ul Madaris Al-Arabia Pakistan · qualified Quran teacher with Tajweed"),
]
CERTS = [
 ("Generative AI Application Developer", "ASPIRE Pakistan"),
 ("Advanced Search Engine Optimization", "Coursera · Dec 2024"),
 ("Google SEO Fundamentals", "Oct 2024"),
 ("Graphic Design · Search Engine Optimization · Digital Marketing · Freelancing", "DigiSkills.pk · 2019"),
]
LEARNING = "Digital Marketing — NITSEP (in progress)"
LANGUAGES = "Urdu (native)  ·  Arabic (advanced, classical)  ·  English (professional)"
