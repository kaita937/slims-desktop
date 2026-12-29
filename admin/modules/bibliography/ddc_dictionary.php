<?php
/**
 * Curated bilingual (Indonesian & English) DDC classification dictionary
 * used as offline fallback when ISBN lookup yields no result or offline.
 */

if (!defined('INDEX_AUTH') || INDEX_AUTH != 1) {
    die('can not access this file directly');
}

return [
    // 000 - Computer science, information & general works
    [
        'ddc' => '005.133',
        'label' => 'Bahasa Pemrograman (Python, Java, PHP, C++, JavaScript)',
        'phrases' => ['pemrograman python', 'algoritma dan pemrograman', 'bahasa pemrograman', 'programming language', 'python programming', 'java programming', 'web programming', 'pemrograman web', 'belajar php', 'pemrograman javascript'],
        'keywords' => ['python', 'java', 'javascript', 'typescript', 'php', 'golang', 'rust', 'kotlin', 'swift', 'ruby', 'coding', 'pemrograman', 'programming', 'algoritma', 'algorithm', 'laravel', 'react', 'nodejs']
    ],
    [
        'ddc' => '005.75',
        'label' => 'Basis Data & Sistem Manajemen Database',
        'phrases' => ['basis data', 'manajemen database', 'relational database', 'sistem basis data', 'database management'],
        'keywords' => ['database', 'mysql', 'mariadb', 'postgresql', 'sql', 'mongodb', 'oracle', 'nosql', 'rdbms']
    ],
    [
        'ddc' => '006.3',
        'label' => 'Kecerdasan Buatan & Pembelajaran Mesin',
        'phrases' => ['kecerdasan buatan', 'artificial intelligence', 'machine learning', 'deep learning', 'data mining', 'jaringan saraf tiruan'],
        'keywords' => ['kecerdasan', 'ai', 'neural', 'chatbot', 'nlp', 'llm']
    ],
    [
        'ddc' => '006.7',
        'label' => 'Multimedia & Pengembangan Aplikasi Web',
        'phrases' => ['aplikasi web', 'desain web', 'web application', 'web design', 'desain antarmuka'],
        'keywords' => ['html', 'css', 'ajax', 'xml', 'frontend', 'website', 'multimedia', 'ui', 'ux']
    ],
    [
        'ddc' => '005.4',
        'label' => 'Sistem Operasi & Perangkat Lunak Sistem',
        'phrases' => ['sistem operasi', 'operating system', 'open source', 'perangkat lunak terbuka'],
        'keywords' => ['linux', 'ubuntu', 'debian', 'windows', 'macos', 'unix', 'kernel']
    ],
    [
        'ddc' => '005.8',
        'label' => 'Keamanan Komputer & Jaringan Siber',
        'phrases' => ['keamanan komputer', 'keamanan jaringan', 'keamanan siber', 'cyber security', 'information security'],
        'keywords' => ['keamanan', 'security', 'kriptografi', 'cryptography', 'hacking', 'firewall', 'enkripsi']
    ],
    [
        'ddc' => '004.6',
        'label' => 'Jaringan Komputer & Komunikasi Data',
        'phrases' => ['jaringan komputer', 'komunikasi data', 'computer network', 'cloud computing'],
        'keywords' => ['jaringan', 'network', 'tcp', 'router', 'mikrotik', 'cisco', 'internet', 'iot']
    ],
    [
        'ddc' => '005.1',
        'label' => 'Rekayasa Perangkat Lunak & Pengembangan Sistem',
        'phrases' => ['rekayasa perangkat lunak', 'software engineering', 'siklus hidup perangkat lunak', 'agile software'],
        'keywords' => ['software', 'perangkat lunak', 'uml', 'scrum', 'devops', 'testing']
    ],
    [
        'ddc' => '004',
        'label' => 'Ilmu Komputer & Teknologi Informasi Umum',
        'phrases' => ['teknologi informasi', 'ilmu komputer', 'sistem informasi', 'pengantar komputer', 'information technology'],
        'keywords' => ['komputer', 'computer', 'informatika', 'informatics', 'digital', 'tik']
    ],
    [
        'ddc' => '025.4',
        'label' => 'Klasifikasi, Pengatalogan & Indeks Perpustakaan',
        'phrases' => ['klasifikasi persepuluhan', 'tajuk subjek', 'pengatalogan', 'dewey decimal', 'metadata perpustakaan'],
        'keywords' => ['klasifikasi', 'katalogisasi', 'katalog', 'aacr2', 'rda', 'marc', 'ddc', 'metadata']
    ],
    [
        'ddc' => '025',
        'label' => 'Pengolahan & Layanan Perpustakaan',
        'phrases' => ['manajemen perpustakaan', 'otomasi perpustakaan', 'sirkulasi perpustakaan', 'perpustakaan digital', 'layanan perpustakaan'],
        'keywords' => ['slims', 'senayan', 'opac', 'sirkulasi', 'repositori', 'arsip']
    ],
    [
        'ddc' => '020',
        'label' => 'Ilmu Perpustakaan & Informasi',
        'phrases' => ['ilmu perpustakaan', 'library science', 'kepustakawanan', 'information science'],
        'keywords' => ['perpustakaan', 'pustakawan', 'library', 'librarian', 'literasi']
    ],
    [
        'ddc' => '070',
        'label' => 'Jurnalistik, Penerbitan & Media Massa',
        'phrases' => ['ilmu komunikasi massa', 'jurnalistik modern', 'penulisan berita'],
        'keywords' => ['jurnalistik', 'journalism', 'pers', 'surat kabar', 'penerbitan', 'media massa']
    ],

    // 100 - Philosophy & psychology
    [
        'ddc' => '155.4',
        'label' => 'Psikologi Anak & Perkembangan Anak',
        'phrases' => ['psikologi anak', 'perkembangan anak', 'tumbuh kembang anak', 'child psychology'],
        'keywords' => ['parenting', 'anak usia dini', 'remaja']
    ],
    [
        'ddc' => '158',
        'label' => 'Psikologi Terapan & Pengembangan Diri',
        'phrases' => ['pengembangan diri', 'self improvement', 'kecerdasan emosional', 'manajemen stres', 'motivasi hidup'],
        'keywords' => ['motivasi', 'kebiasaan', 'habit', 'mindset', 'produktif', 'kepemimpinan diri']
    ],
    [
        'ddc' => '150',
        'label' => 'Psikologi Umum',
        'phrases' => ['pengantar psikologi', 'psikologi pendidikan', 'psikologi sosial', 'psikologi kepribadian'],
        'keywords' => ['psikologi', 'psychology', 'mental', 'perilaku', 'kepribadian', 'kognitif']
    ],
    [
        'ddc' => '170',
        'label' => 'Etika & Filsafat Moral',
        'phrases' => ['etika profesi', 'filsafat moral', 'etika bisnis'],
        'keywords' => ['etika', 'ethics', 'moral', 'budi pekerti']
    ],
    [
        'ddc' => '160',
        'label' => 'Logika & Penalaran',
        'phrases' => ['logika ilmiah', 'berpikir kritis', 'critical thinking'],
        'keywords' => ['logika', 'logic', 'silogisme', 'penalaran']
    ],
    [
        'ddc' => '100',
        'label' => 'Filsafat Umum',
        'phrases' => ['pengantar filsafat', 'sejarah filsafat', 'filsafat ilmu'],
        'keywords' => ['filsafat', 'philosophy', 'filsuf', 'epistemologi', 'ontologi']
    ],

    // 200 - Religion
    [
        'ddc' => '297.122',
        'label' => 'Al-Qur\'an & Ilmu Tafsir',
        'phrases' => ['ulumul quran', 'tafsir al quran', 'ilmu tafsir', 'terjemah al quran'],
        'keywords' => ['quran', 'tafsir', 'tajwid', 'tahfidz']
    ],
    [
        'ddc' => '297.124',
        'label' => 'Hadits & Ilmu Hadits',
        'phrases' => ['ulumul hadits', 'ilmu hadits', 'syarah hadits', 'hadits shahih'],
        'keywords' => ['hadits', 'hadis', 'bukhari', 'muslim', 'sunnah']
    ],
    [
        'ddc' => '297.4',
        'label' => 'Fikih & Hukum Islam',
        'phrases' => ['hukum islam', 'fikih muamalah', 'fikih ibadah', 'ushul fiqh', 'fikih kontemporer'],
        'keywords' => ['fikih', 'fiqh', 'fiqih', 'syariah', 'halal', 'zakat', 'wakaf', 'sholat', 'puasa']
    ],
    [
        'ddc' => '297.5',
        'label' => 'Akhlak, Tasawuf & Spiritualitas Islam',
        'phrases' => ['akhlak tasawuf', 'bimbingan rohani islam', 'tasawuf modern'],
        'keywords' => ['akhlak', 'tasawuf', 'sufi', 'doa', 'dzikir']
    ],
    [
        'ddc' => '297.9',
        'label' => 'Sejarah Islam & Sirah Nabawiyah',
        'phrases' => ['sejarah islam', 'sirah nabawiyah', 'sejarah peradaban islam', 'kisah nabi'],
        'keywords' => ['sirah', 'khulafaur', 'rasulullah', 'sahabat nabi']
    ],
    [
        'ddc' => '297',
        'label' => 'Agama Islam Umum',
        'phrases' => ['pendidikan agama islam', 'studi islam', 'islamic studies', 'agama islam'],
        'keywords' => ['islam', 'muslim', 'aqidah', 'akidah', 'tauhid', 'dakwah', 'pesantren', 'masjid']
    ],
    [
        'ddc' => '220',
        'label' => 'Alkitab & Studi Kekristenan',
        'phrases' => ['perjanjian lama', 'perjanjian baru', 'tafsir alkitab', 'teologi kristen'],
        'keywords' => ['alkitab', 'bible', 'kristen', 'katolik', 'teologi', 'gereja']
    ],
    [
        'ddc' => '294.3',
        'label' => 'Agama Buddha',
        'phrases' => ['ajaran buddha', 'agama buddha'],
        'keywords' => ['buddha', 'buddhisme', 'dharma', 'tripitaka']
    ],
    [
        'ddc' => '294.5',
        'label' => 'Agama Hindu',
        'phrases' => ['ajaran hindu', 'agama hindu'],
        'keywords' => ['hindu', 'hinduisme', 'weda', 'bhagavad']
    ],
    [
        'ddc' => '200',
        'label' => 'Agama & Studi Keagamaan Umum',
        'phrases' => ['ilmu perbandingan agama', 'sosiologi agama'],
        'keywords' => ['agama', 'religion', 'spiritualitas', 'keagamaan']
    ],

    // 300 - Social sciences
    [
        'ddc' => '301',
        'label' => 'Sosiologi & Antropologi',
        'phrases' => ['sosiologi masyarakat', 'antropologi budaya', 'perubahan sosial'],
        'keywords' => ['sosiologi', 'sociology', 'antropologi', 'masyarakat', 'sosial', 'budaya']
    ],
    [
        'ddc' => '310',
        'label' => 'Statistika Umum & Kependudukan',
        'phrases' => ['statistik deskriptif', 'statistika sosial', 'metode statistik'],
        'keywords' => ['statistik', 'statistika', 'sensus', 'demografi', 'kependudukan']
    ],
    [
        'ddc' => '320',
        'label' => 'Ilmu Politik & Pemerintahan',
        'phrases' => ['ilmu politik', 'hubungan internasional', 'sistem politik indonesia'],
        'keywords' => ['politik', 'politics', 'demokrasi', 'pemilu', 'partai', 'geopolitik', 'diplomasi']
    ],
    [
        'ddc' => '332',
        'label' => 'Keuangan, Perbankan & Investasi',
        'phrases' => ['pasar modal', 'ekonomi keuangan', 'manajemen perbankan', 'investasi saham', 'literasi keuangan'],
        'keywords' => ['keuangan', 'finance', 'perbankan', 'bank', 'saham', 'investasi', 'pajak', 'moneter']
    ],
    [
        'ddc' => '330',
        'label' => 'Ilmu Ekonomi & Pembangunan',
        'phrases' => ['ilmu ekonomi', 'ekonomi makro', 'ekonomi mikro', 'ekonomi pembangunan', 'ekonomi syariah'],
        'keywords' => ['ekonomi', 'economics', 'makroekonomi', 'mikroekonomi', 'kemiskinan', 'koperasi']
    ],
    [
        'ddc' => '345',
        'label' => 'Hukum Pidana & Kriminologi',
        'phrases' => ['hukum pidana', 'tindak pidana', 'tindak pidana korupsi', 'criminal law'],
        'keywords' => ['pidana', 'korupsi', 'kriminologi', 'kejahatan']
    ],
    [
        'ddc' => '346',
        'label' => 'Hukum Perdata & Hukum Bisnis',
        'phrases' => ['hukum perdata', 'hukum bisnis', 'hukum perjanjian', 'hukum dagang'],
        'keywords' => ['perdata', 'kontrak', 'agraria', 'perusahaan', 'hak cipta']
    ],
    [
        'ddc' => '342',
        'label' => 'Hukum Tata Negara & Konstitusi',
        'phrases' => ['hukum tata negara', 'hukum administrasi negara', 'undang undang dasar'],
        'keywords' => ['konstitusi', 'uud', 'otonomi daerah', 'pemerintahan daerah']
    ],
    [
        'ddc' => '340',
        'label' => 'Ilmu Hukum Umum',
        'phrases' => ['pengantar ilmu hukum', 'filsafat hukum', 'sistem hukum indonesia'],
        'keywords' => ['hukum', 'law', 'undang', 'peraturan', 'pengadilan', 'advokat']
    ],
    [
        'ddc' => '351',
        'label' => 'Administrasi Publik & Kebijakan Pemerintah',
        'phrases' => ['administrasi publik', 'kebijakan publik', 'tata kelola pemerintahan', 'pelayanan publik'],
        'keywords' => ['birokrasi', 'administrasi negara', 'asn', 'aparatur']
    ],
    [
        'ddc' => '362',
        'label' => 'Kesejahteraan Sosial & Manajemen Layanan Kesehatan',
        'phrases' => ['manajemen rumah sakit', 'kesehatan masyarakat', 'pelayanan sosial', 'kesejahteraan sosial'],
        'keywords' => ['rumah sakit', 'puskesmas', 'bencana', 'disabilitas', 'sosial']
    ],
    [
        'ddc' => '371',
        'label' => 'Kurikulum, Metodologi Pembelajaran & Guru',
        'phrases' => ['metode pembelajaran', 'strategi pembelajaran', 'pengembangan kurikulum', 'manajemen sekolah', 'media pembelajaran'],
        'keywords' => ['kurikulum', 'guru', 'mengajar', 'pedagogi', 'pembelajaran', 'evaluasi belajar', 'modul ajar']
    ],
    [
        'ddc' => '372',
        'label' => 'Pendidikan Dasar & Anak Usia Dini (PAUD)',
        'phrases' => ['pendidikan anak usia dini', 'pendidikan dasar', 'sekolah dasar', 'taman kanak'],
        'keywords' => ['paud', 'sd', 'tk', 'membaca permulaan', 'berhitung']
    ],
    [
        'ddc' => '378',
        'label' => 'Pendidikan Tinggi & Riset Akademik',
        'phrases' => ['perguruan tinggi', 'metodologi penelitian skripsi', 'panduan skripsi'],
        'keywords' => ['universitas', 'kampus', 'mahasiswa', 'skripsi', 'tesis', 'disertasi']
    ],
    [
        'ddc' => '370',
        'label' => 'Ilmu Pendidikan Umum',
        'phrases' => ['ilmu pendidikan', 'psikologi pendidikan', 'filsafat pendidikan', 'sistem pendidikan'],
        'keywords' => ['pendidikan', 'education', 'sekolah', 'belajar', 'siswa', 'kurikulum merdeka']
    ],

    // 400 - Language
    [
        'ddc' => '499.221',
        'label' => 'Bahasa Indonesia & Tata Bahasa',
        'phrases' => ['bahasa indonesia', 'tata bahasa baku', 'ejaan bahasa indonesia', 'keterampilan berbahasa'],
        'keywords' => ['kbbi', 'eyd', 'kalimat efektif', 'morfologi', 'sintaksis', 'pantun']
    ],
    [
        'ddc' => '420',
        'label' => 'Bahasa Inggris',
        'phrases' => ['bahasa inggris', 'english grammar', 'academic writing'],
        'keywords' => ['english', 'toefl', 'ielts', 'grammar', 'vocabulary', 'speaking']
    ],
    [
        'ddc' => '492.7',
        'label' => 'Bahasa Arab',
        'phrases' => ['bahasa arab', 'nahwu sharaf', 'nahwu shorof'],
        'keywords' => ['arab', 'nahwu', 'sharaf', 'mufradat']
    ],
    [
        'ddc' => '410',
        'label' => 'Linguistik & Ilmu Bahasa Umum',
        'phrases' => ['pengantar linguistik', 'ilmu bahasa', 'analisis wacana'],
        'keywords' => ['linguistik', 'linguistics', 'semantik', 'fonologi', 'terjemahan', 'kamus']
    ],

    // 500 - Pure science
    [
        'ddc' => '515',
        'label' => 'Kalkulus & Analisis Matematika',
        'phrases' => ['kalkulus lanjut', 'persamaan diferensial', 'analisis real'],
        'keywords' => ['kalkulus', 'calculus', 'integral', 'turunan', 'diferensial']
    ],
    [
        'ddc' => '519',
        'label' => 'Probabilitas & Statistika Matematika',
        'phrases' => ['teori peluang', 'probabilitas dan statistik', 'riset operasi'],
        'keywords' => ['probabilitas', 'peluang', 'regresi', 'stokastik']
    ],
    [
        'ddc' => '510',
        'label' => 'Matematika Umum & Aljabar',
        'phrases' => ['matematika diskrit', 'aljabar linear', 'matematika dasar', 'teori bilangan'],
        'keywords' => ['matematika', 'mathematics', 'aljabar', 'geometri', 'trigonometri', 'matriks']
    ],
    [
        'ddc' => '530',
        'label' => 'Fisika',
        'phrases' => ['fisika dasar', 'mekanika kuantum', 'fisika modern', 'termodinamika'],
        'keywords' => ['fisika', 'physics', 'mekanika', 'listrik', 'magnet', 'optik', 'energi']
    ],
    [
        'ddc' => '540',
        'label' => 'Kimia',
        'phrases' => ['kimia dasar', 'kimia organik', 'kimia analitik', 'biokimia'],
        'keywords' => ['kimia', 'chemistry', 'molekul', 'reaksi kimia', 'stoikiometri']
    ],
    [
        'ddc' => '550',
        'label' => 'Ilmu Bumi, Geologi & Meteorologi',
        'phrases' => ['geologi indonesia', 'ilmu kebumian', 'perubahan iklim'],
        'keywords' => ['geologi', 'gunung berapi', 'gempa', 'meteorologi', 'iklim', 'oseanografi']
    ],
    [
        'ddc' => '570',
        'label' => 'Biologi & Ilmu Hayati',
        'phrases' => ['biologi sel', 'biologi molekuler', 'ekologi lingkungan', 'genetika dasar'],
        'keywords' => ['biologi', 'biology', 'ekologi', 'genetika', 'sel', 'evolusi', 'mikrobiologi']
    ],
    [
        'ddc' => '580',
        'label' => 'Botani & Tumbuhan',
        'phrases' => ['fisiologi tumbuhan', 'taksonomi tumbuhan'],
        'keywords' => ['botani', 'tumbuhan', 'flora', 'tanaman']
    ],
    [
        'ddc' => '590',
        'label' => 'Zoologi & Hewan',
        'phrases' => ['biologi hewan', 'perilaku satwa'],
        'keywords' => ['zoologi', 'hewan', 'fauna', 'satwa', 'serangga']
    ],
    [
        'ddc' => '500',
        'label' => 'Ilmu Pengetahuan Alam (Sains Umum)',
        'phrases' => ['ilmu pengetahuan alam', 'metode ilmiah', 'ensiklopedia sains'],
        'keywords' => ['sains', 'science', 'ipa', 'penelitian ilmiah']
    ],

    // 600 - Technology & applied sciences
    [
        'ddc' => '615',
        'label' => 'Farmasi & Farmakologi',
        'phrases' => ['ilmu farmasi', 'farmakologi klinik', 'tanaman obat'],
        'keywords' => ['farmasi', 'obat', 'apoteker', 'farmakologi', 'herbal']
    ],
    [
        'ddc' => '616',
        'label' => 'Penyakit & Ilmu Kedokteran Klinis',
        'phrases' => ['penyakit dalam', 'kesehatan jantung', 'kedokteran klinis'],
        'keywords' => ['penyakit', 'diagnosis', 'terapi', 'diabetes', 'hipertensi', 'patologi']
    ],
    [
        'ddc' => '610',
        'label' => 'Ilmu Kedokteran, Keperawatan & Kesehatan',
        'phrases' => ['ilmu keperawatan', 'anatomi fisiologi', 'kedokteran dasar', 'gizi klinik'],
        'keywords' => ['kedokteran', 'kesehatan', 'keperawatan', 'perawat', 'dokter', 'medis', 'anatomi', 'gizi']
    ],
    [
        'ddc' => '621.3',
        'label' => 'Teknik Elektro, Elektronika & Kelistrikan',
        'phrases' => ['teknik elektro', 'rangkaian listrik', 'sistem kendali', 'tenaga listrik'],
        'keywords' => ['elektro', 'elektronika', 'mikrokontroler', 'arduino', 'listrik', 'telekomunikasi']
    ],
    [
        'ddc' => '624',
        'label' => 'Teknik Sipil & Konstruksi',
        'phrases' => ['teknik sipil', 'mekanika struktur', 'konstruksi bangunan', 'beton bertulang'],
        'keywords' => ['sipil', 'struktur', 'jembatan', 'jalan raya', 'pondasi', 'hidrologi']
    ],
    [
        'ddc' => '620',
        'label' => 'Teknik & Rekayasa Umum',
        'phrases' => ['mekanika teknik', 'teknik mesin', 'teknik industri'],
        'keywords' => ['engineering', 'teknik', 'mesin', 'manufaktur', 'otomatisasi']
    ],
    [
        'ddc' => '630',
        'label' => 'Pertanian, Perkebunan & Kehutanan',
        'phrases' => ['ilmu pertanian', 'budidaya tanaman', 'agribisnis pertanian', 'hidroponik'],
        'keywords' => ['pertanian', 'tanaman', 'pupuk', 'agronomi', 'perkebunan', 'petani', 'kehutanan']
    ],
    [
        'ddc' => '636',
        'label' => 'Peternakan & Kedokteran Hewan',
        'phrases' => ['budidaya ternak', 'kesehatan hewan'],
        'keywords' => ['peternakan', 'ternak', 'unggas', 'perikanan', 'akuakultur']
    ],
    [
        'ddc' => '641',
        'label' => 'Tata Boga, Kuliner & Nutrisi',
        'phrases' => ['resep masakan', 'ilmu gizi pangan', 'kuliner nusantara'],
        'keywords' => ['masak', 'kuliner', 'resep', 'kue', 'pangan', 'katering']
    ],
    [
        'ddc' => '657',
        'label' => 'Akuntansi & Auditing',
        'phrases' => ['pengantar akuntansi', 'akuntansi keuangan', 'laporan keuangan', 'akuntansi biaya'],
        'keywords' => ['akuntansi', 'accounting', 'audit', 'auditing', 'neraca', 'jurnal umum']
    ],
    [
        'ddc' => '658.8',
        'label' => 'Pemasaran & Penjualan',
        'phrases' => ['manajemen pemasaran', 'digital marketing', 'riset pasar', 'perilaku konsumen'],
        'keywords' => ['pemasaran', 'marketing', 'penjualan', 'branding', 'iklan', 'ecommerce']
    ],
    [
        'ddc' => '658',
        'label' => 'Manajemen Bisnis & Kewirausahaan',
        'phrases' => ['manajemen strategis', 'sumber daya manusia', 'kewirausahaan modern', 'manajemen operasional', 'manajemen proyek'],
        'keywords' => ['manajemen', 'management', 'bisnis', 'business', 'wirausaha', 'entrepreneur', 'sdm', 'organisasi', 'umkm']
    ],

    // 700 - Arts & recreation
    [
        'ddc' => '720',
        'label' => 'Arsitektur',
        'phrases' => ['desain arsitektur', 'sejarah arsitektur', 'perancangan bangunan'],
        'keywords' => ['arsitektur', 'architecture', 'arsitek', 'interior', 'lansekap']
    ],
    [
        'ddc' => '741.6',
        'label' => 'Desain Grafis & Ilustrasi',
        'phrases' => ['desain grafis', 'desain komunikasi visual', 'tipografi modern'],
        'keywords' => ['grafis', 'dkv', 'ilustrasi', 'komik', 'tipografi', 'poster']
    ],
    [
        'ddc' => '770',
        'label' => 'Fotografi & Videografi',
        'phrases' => ['dasar fotografi', 'teknik fotografi', 'seni fotografi'],
        'keywords' => ['fotografi', 'photography', 'kamera', 'sinematografi']
    ],
    [
        'ddc' => '780',
        'label' => 'Seni Musik',
        'phrases' => ['teori musik', 'sejarah musik', 'musik tradisional'],
        'keywords' => ['musik', 'music', 'gitar', 'piano', 'vokal', 'orkestra', 'gamelan']
    ],
    [
        'ddc' => '796',
        'label' => 'Olahraga & Pendidikan Jasmani',
        'phrases' => ['pendidikan jasmani', 'olahraga prestasi', 'sepak bola'],
        'keywords' => ['olahraga', 'sports', 'sepakbola', 'bulutangkis', 'basket', 'atletik', 'pencak silat']
    ],
    [
        'ddc' => '700',
        'label' => 'Kesenian & Budaya Visual Umum',
        'phrases' => ['seni rupa', 'sejarah seni', 'seni budaya'],
        'keywords' => ['seni', 'kesenian', 'lukis', 'batik', 'tari', 'teater', 'wayang']
    ],

    // 800 - Literature
    [
        'ddc' => '899.221',
        'label' => 'Sastra & Fiksi Indonesia (Novel, Cerpen, Puisi)',
        'phrases' => ['sastra indonesia', 'fiksi indonesia', 'novel indonesia', 'kumpulan cerpen', 'antologi puisi'],
        'keywords' => ['novel', 'cerpen', 'puisi', 'prosa', 'sastra', 'roman', 'hikayat', 'sajak', 'laskar', 'bumi manusia']
    ],
    [
        'ddc' => '823',
        'label' => 'Fiksi & Novel Berbahasa Inggris',
        'phrases' => ['english literature', 'english novel', 'classic fiction'],
        'keywords' => ['fiction', 'thriller', 'mystery', 'fantasy']
    ],
    [
        'ddc' => '808',
        'label' => 'Retorika, Kepenulisan & Sastra Umum',
        'phrases' => ['teknik menulis kreatif', 'karya tulis ilmiah', 'apresiasi sastra'],
        'keywords' => ['menulis', 'kepenulisan', 'retorika', 'esai', 'dramaturgi']
    ],

    // 900 - History & geography
    [
        'ddc' => '910',
        'label' => 'Geografi, Peta & Perjalanan',
        'phrases' => ['geografi indonesia', 'catatan perjalanan', 'ilmu bumi sosial'],
        'keywords' => ['geografi', 'geography', 'atlas', 'peta', 'pariwisata', 'wisata', 'jelajah']
    ],
    [
        'ddc' => '920',
        'label' => 'Biografi & Memoar Tokoh',
        'phrases' => ['biografi tokoh', 'otobiografi tokoh', 'kisah hidup'],
        'keywords' => ['biografi', 'biography', 'autobiografi', 'memoar', 'pahlawan']
    ],
    [
        'ddc' => '959.8',
        'label' => 'Sejarah Indonesia & Nusantara',
        'phrases' => ['sejarah indonesia', 'sejarah nusantara', 'kemerdekaan indonesia', 'kerajaan nusantara', 'orde baru'],
        'keywords' => ['nusantara', 'majapahit', 'sriwijaya', 'proklamasi', 'kolonial', 'reformasi']
    ],
    [
        'ddc' => '909',
        'label' => 'Sejarah Dunia & Peradaban',
        'phrases' => ['sejarah dunia', 'sejarah peradaban', 'world history', 'perang dunia'],
        'keywords' => ['sejarah', 'history', 'peradaban', 'revolusi', 'historis']
    ],
];
