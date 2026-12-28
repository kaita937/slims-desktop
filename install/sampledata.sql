-- SENAYAN Library Automation
-- Version 3.0 stable 9
-- Sample data for senayan library automation

--
-- Dumping data for table `biblio`
--

INSERT IGNORE INTO `biblio` (`biblio_id`, `gmd_id`, `title`, `edition`, `isbn_issn`, `publisher_id`, `publish_year`, `collation`, `series_title`, `call_number`, `language_id`, `source`, `publish_place_id`, `classification`, `notes`, `image`, `file_att`, `opac_hide`, `promoted`, `input_date`, `last_update`) VALUES
(1, 1, 'PHP 5 for dummies', NULL, '0764541668', 1, 2004, 'xiv, 392 p. : ill. ; 24 cm.', 'For dummies', '005.13/3-22 Jan p', 'en', NULL, 1, '005.13/3 22', NULL, 'php5_dummies.jpg', NULL, 0, 0, '2007-11-29 15:36:50', '2007-11-29 16:26:59'),
(2, 1, 'Linux In a Nutshell', 'Fifth Edition', '9780596009304', 2, 2005, 'xiv, 925 p. : ill. ; 23 cm.', 'In a Nutshell', '005.4/32-22 Ell l', 'en', NULL, 2, '005.4/32 22', NULL, 'linux_in_a_nutshell.jpg', NULL, 0, 0, '2007-11-29 15:53:35', '2007-11-29 16:26:10'),
(3, 1, 'The Definitive Guide to MySQL 5', NULL, '9781590595350', 3, 2005, '784p.', 'Definitive Guide Series', '005.75/85-22 Kof d', 'en', NULL, NULL, '005.75/85 22', NULL, 'mysql_def_guide.jpg', NULL, 0, 0, '2007-11-29 16:01:08', '2007-11-29 16:26:33'),
(4, 1, 'Cathedral and the Bazaar: Musings on Linux and Open Source by an Accidental Revolutionary', NULL, '0-596-00108-8', 2, 2001, '208p.', NULL, '005.4/3222 Ray c', 'en', NULL, 2, '005.4/32 22', 'The Cathedral & the Bazaar is a must for anyone who cares about the future of the computer industry or the dynamics of the information economy. This revised and expanded paperback edition includes new material on open source developments in 1999 and 2000. Raymond''s clear and effective writing style accurately describing the benefits of open source software has been key to its success. (Source: http://safari.oreilly.com/0596001088)', 'cathedral_bazaar.jpg', 'cathedral-bazaar.pdf', 0, 0, '2007-11-29 16:14:44', '2007-11-29 16:25:43'),
(5, 1, 'Producing open source software : how to run a successful free software project', '1st ed.', '9780596007591', 2, 2005, 'xx, 279 p. ; 24 cm.', NULL, '005.1-22 Fog p', 'en', NULL, 2, '005.1 22', 'Includes index.', 'producing_oss.jpg', NULL, 0, 0, '2007-11-29 16:20:45', '2007-11-29 16:31:21'),
(6, 1, 'PostgreSQL : a comprehensive guide to building, programming, and administering PostgreSQL databases', '1st ed.', '0735712573', 4, 2003, 'xvii, 790 p. : ill. ; 23cm.', 'DeveloperÃ¢â‚¬â„¢s library', '005.75/85-22 Kor p', 'en', NULL, 3, '005.75/85 22', 'PostgreSQL is the world''s most advanced open-source database. PostgreSQL is the most comprehensive, in-depth, and easy-to-read guide to this award-winning database. This book starts with a thorough overview of SQL, a description of all PostgreSQL data types, and a complete explanation of PostgreSQL commands.', 'postgresql.jpg', NULL, 0, 0, '2007-11-29 16:29:33', NOW()),
(7, 1, 'Web application architecture : principles, protocols, and practices', NULL, '0471486566', 5, 2003, 'xi, 357 p. : ill. ; 23 cm.', NULL, '005.7/2-21 Leo w', 'en', NULL, 1, '005.7/2 21', 'An in-depth examination of the core concepts and general principles of Web application development.\r\nThis book uses examples from specific technologies (e.g., servlet API or XSL), without promoting or endorsing particular platforms or APIs. Such knowledge is critical when designing and debugging complex systems. This conceptual understanding makes it easier to learn new APIs that arise in the rapidly changing Internet environment.', 'webapp_arch.jpg', NULL, 0, 0, '2007-11-29 16:41:57', '2007-11-29 16:32:46'),
(8, 1, 'Ajax : creating Web pages with asynchronous JavaScript and XML', NULL, '9780132272674', 6, 2007, 'xxii, 384 p. : ill. ; 24 cm.', 'Bruce PerensÃ¢â‚¬â„¢ Open Source series', '006.7/86-22 Woy a', 'en', NULL, 4, '006.7/86 22', 'Using Ajax, you can build Web applications with the sophistication and usability of traditional desktop applications and you can do it using standards and open source software. Now, for the first time, there''s an easy, example-driven guide to Ajax for every Web and open source developer, regardless of experience.', 'ajax.jpg', NULL, 0, 0, '2007-11-29 16:47:20', NOW()),
(9, 1, 'The organization of information', '2nd ed.', '1563089769', 7, 2004, 'xxvii, 417 p. : ill. ; 27 cm.', 'Library and information science text series', '025-22 Tay o', 'en', NULL, 5, '025 22', 'A basic textbook for students of library and information studies, and a guide for practicing school library media specialists. Describes the impact of global forces and the school district on the development and operation of a media center, the technical and human side of management, programmatic activities, supportive services to students, and the quality and quantity of resources available to support programs.', 'organization_information.jpg', NULL, 0, 0, '2007-11-29 16:54:12', '2007-11-29 16:27:20'),
(10, 1, 'Library and Information Center Management', '7th ed.', '9781591584063', 7, 2007, 'xxviii, 492 p. : ill. ; 27 cm.', 'Library and information science text series', '025.1-22 Stu l', 'en', NULL, 5, '025.1 22', NULL, 'library_info_center.JPG', NULL, 0, 0, '2007-11-29 16:58:51', '2007-11-29 16:27:40'),
(11, 1, 'Information Architecture for the World Wide Web: Designing Large-Scale Web Sites', '2nd ed.', '9780596000356', 2, 2002, '500p.', NULL, '006.7-22 Mor i', 'en', NULL, 6, '006.7 22', 'Information Architecture for the World Wide Web is about applying the principles of architecture and library science to web site design. Each website is like a public building, available for tourists and regulars alike to breeze through at their leisure. The job of the architect is to set up the framework for the site to make it comfortable and inviting for people to visit, relax in, and perhaps even return to someday.', 'information_arch.jpg', NULL, 0, 0, '2007-11-29 17:26:14', '2007-11-29 16:32:25'),
(12, 1, 'Corruption and development', NULL, '9780714649023', 8, 1998, '166 p. : ill. ; 22 cm.', NULL, '364.1 Rob c', 'en', NULL, 7, '364.1/322/091724 21', 'The articles assembled in this volume offer a fresh approach to analysing the problem of corruption in developing countries and the k means to tackle the phenomenon.', 'corruption_development.jpg', NULL, 0, 0, '2007-11-29 17:45:30', '2007-11-29 16:20:53'),
(13, 1, 'Corruption and development : the anti-corruption campaigns', NULL, '0230525504', 9, 2007, '310p.', NULL, '364.1 Bra c', 'en', NULL, 8, '364.1/323091724 22', 'This book provides a multidisciplinary interrogation of the global anti-corruption campaigns of the last ten years, arguing that while some positive change is observable, the period is also replete with perverse consequences and unintended outcomes', 'corruption_development_anti_campaign.jpg', NULL, 0, 0, '2007-11-29 17:49:49', '2007-11-29 16:19:48'),
(14, 1, 'Pigs at the trough : how corporate greed and political corruption are undermining America', NULL, '1400047714', 10, 2003, '275 p. ; 22 cm.', NULL, '364.1323 Huf p', 'en', NULL, 8, '364.1323', NULL, 'pigs_at_trough.jpg', NULL, 0, 0, '2007-11-29 17:56:00', '2007-11-29 16:18:33'),
(15, 1, 'Lords of poverty : the power, prestige, and corruption of the international aid business', NULL, '9780871134691', 11, 1994, 'xvi, 234 p. ; 22 cm.', NULL, '338.9 Han l', 'en', NULL, 8, '338.9/1/091724 20', 'Lords of Poverty is a case study in betrayals of a public trust. The shortcomings of aid are numerous, and serious enough to raise questions about the viability of the practice at its most fundamental levels. Hancocks report is thorough, deeply shocking, and certain to cause critical reevaluation of the governments motives in giving foreign aid, and of the true needs of our intended beneficiaries.', 'lords_of_poverty.jpg', NULL, 0, 0, '2007-11-29 18:08:13', '2007-11-29 16:13:11');


-- --------------------------------------------------------

--
-- Dumping data for table `biblio_author`
--

INSERT IGNORE INTO `biblio_author` (`biblio_id`, `author_id`, `level`) VALUES
(1, 1, 1),
(2, 2, 1),
(2, 3, 2),
(2, 4, 2),
(2, 5, 2),
(2, 6, 2),
(3, 7, 1),
(3, 8, 2),
(4, 9, 1),
(5, 10, 1),
(6, 11, 1),
(6, 12, 2),
(7, 13, 1),
(7, 14, 2),
(8, 15, 1),
(9, 16, 1),
(10, 17, 1),
(10, 18, 2),
(11, 19, 1),
(11, 20, 2),
(12, 21, 1),
(13, 22, 1),
(14, 23, 1),
(15, 24, 1);

-- --------------------------------------------------------

--
-- Dumping data for table `biblio_topic`
--

INSERT IGNORE INTO `biblio_topic` (`biblio_id`, `topic_id`, `level`) VALUES
(1, 1, 1),
(1, 2, 2),
(2, 3, 1),
(2, 4, 2),
(2, 5, 2),
(3, 1, 1),
(3, 6, 2),
(3, 7, 2),
(4, 4, 1),
(4, 8, 2),
(5, 8, 1),
(5, 9, 2),
(6, 1, 1),
(6, 7, 2),
(7, 2, 1),
(7, 10, 2),
(8, 1, 1),
(8, 2, 2),
(9, 11, 1),
(9, 12, 2),
(9, 13, 2),
(10, 11, 1),
(10, 14, 2),
(12, 15, 1),
(12, 16, 2),
(13, 15, 1),
(14, 15, 1),
(15, 15, 1),
(15, 17, 2);

-- --------------------------------------------------------

--
-- Dumping data for table `item`
--

INSERT IGNORE INTO `item` (`item_id`, `biblio_id`, `coll_type_id`, `item_code`, `inventory_code`, `received_date`, `supplier_id`, `order_no`, `location_id`, `order_date`, `item_status_id`, `site`, `source`, `invoice`, `price`, `price_currency`, `invoice_date`, `input_date`, `last_update`) VALUES
(1, 8, 1, 'B00001', 'INV/B00001', NULL, '0', '', 'SL', NULL, '0', '', 1, '', 500000, 'Rupiah', NULL, '2008-12-26 22:11:10', '2008-12-26 22:14:13'),
(2, 6, 1, 'B00002', 'INV/B00002', NULL, '0', '', 'SL', NULL, '0', '', 1, '', 700000, 'Rupiah', NULL, '2008-12-26 22:11:45', '2008-12-26 22:13:45'),
(3, 15, 1, 'B00003', 'INV/B00003', NULL, '0', '', 'SL', NULL, '0', '', 1, '', 300000, 'Rupiah', NULL, '2008-12-26 22:15:09', '2008-12-26 22:15:09'),
(4, 14, 1, 'B00004', 'INV/B00004', NULL, '0', '', 'SL', NULL, '0', '', 1, '', 250000, 'Rupiah', NULL, '2008-12-26 22:15:49', '2008-12-26 22:15:49'),
(5, 13, 1, 'B00005', 'INV/B00005', NULL, '0', '', 'SL', NULL, '0', '', 2, '', 0, NULL, NULL, '2008-12-26 22:17:04', '2008-12-26 22:17:04'),
(6, 12, 1, 'B00006', 'INV/B00006', NULL, '0', '', 'SL', NULL, '0', '', 1, '', 350000, 'Rupiah', NULL, '2008-12-26 22:17:52', '2008-12-26 22:17:52'),
(7, 4, 1, 'B00007', 'INV/B00007', NULL, '0', '', 'SL', NULL, '0', '', 1, '', 450000, 'Rupiah', NULL, '2008-12-26 22:18:29', '2008-12-26 22:18:29'),
(8, 4, 1, 'B00008', 'INV/B00008', NULL, '0', '', 'SL', NULL, '0', '', 2, '', 0, NULL, NULL, '2008-12-26 22:18:51', '2008-12-26 22:18:51'),
(9, 2, 1, 'B00009', 'INV/B00009', NULL, '0', '', 'SL', NULL, '0', '', 1, '', 630000, 'Rupiah', NULL, '2008-12-26 22:19:28', '2008-12-26 22:19:28'),
(10, 2, 1, 'B00010', 'INV/B00010', NULL, '0', '', 'SL', NULL, '0', '', 1, '', 630000, 'Rupiah', NULL, '2008-12-26 22:19:57', '2008-12-26 22:19:57');

-- --------------------------------------------------------

--
-- Dumping data for table `mst_author`
--

INSERT IGNORE INTO `mst_author` (`author_id`, `author_name`, `authority_type`, `input_date`, `last_update`) VALUES
(1, 'Valade, Janet', 'p', '2007-11-29', '2007-11-29'),
(2, 'Siever, Ellen', 'p', '2007-11-29', '2007-11-29'),
(3, 'Love, Robert', 'p', '2007-11-29', '2007-11-29'),
(4, 'Robbins, Arnold', 'p', '2007-11-29', '2007-11-29'),
(5, 'Figgins, Stephen', 'p', '2007-11-29', '2007-11-29'),
(6, 'Weber, Aaron', 'p', '2007-11-29', '2007-11-29'),
(7, 'Kofler, Michael', 'p', '2007-11-29', '2007-11-29'),
(8, 'Kramer, David', 'p', '2007-11-29', '2007-11-29'),
(9, 'Raymond, Eric', 'p', '2007-11-29', '2007-11-29'),
(10, 'Fogel, Karl', 'p', '2007-11-29', '2007-11-29'),
(11, 'Douglas, Korry', 'p', '2007-11-29', '2007-11-29'),
(12, 'Douglas, Susan', 'p', '2007-11-29', '2007-11-29'),
(13, 'Shklar, Leon', 'p', '2007-11-29', '2007-11-29'),
(14, 'Rosen, Richard', 'p', '2007-11-29', '2007-11-29'),
(15, 'Woychowsky, Edmond', 'p', '2007-11-29', '2007-11-29'),
(16, 'Taylor, Arlene G.', 'p', '2007-11-29', '2007-11-29'),
(17, 'Stueart, Robert D.', 'p', '2007-11-29', '2007-11-29'),
(18, 'Moran, Barbara B.', 'p', '2007-11-29', '2007-11-29'),
(19, 'Morville, Peter', 'p', '2007-11-29', '2007-11-29'),
(20, 'Rosenfeld, Louis', 'p', '2007-11-29', '2007-11-29'),
(21, 'Robinson, Mark', 'p', '2007-11-29', '2007-11-29'),
(22, 'Bracking, Sarah', 'p', '2007-11-29', '2007-11-29'),
(23, 'Huffington, Arianna Stassinopoulos', 'p', '2007-11-29', '2007-11-29'),
(24, 'Hancock, Graham', 'p', '2007-11-29', '2007-11-29');

-- --------------------------------------------------------

--
-- Dumping data for table `mst_place`
--

INSERT IGNORE INTO `mst_place` VALUES
(1, 'Hoboken, NJ', '2007-11-29', '2007-11-29'),
(2, 'Sebastopol, CA', '2007-11-29', '2007-11-29'),
(3, 'Indianapolis', '2007-11-29', '2007-11-29'),
(4, 'Upper Saddle River, NJ', '2007-11-29', '2007-11-29'),
(5, 'Westport, Conn.', '2007-11-29', '2007-11-29'),
(6, 'Cambridge, Mass', '2007-11-29', '2007-11-29'),
(7, 'London', '2007-11-29', '2007-11-29'),
(8, 'New York', '2007-11-29', '2007-11-29');

-- --------------------------------------------------------

--
-- Dumping data for table `mst_publisher`
--

INSERT IGNORE INTO `mst_publisher` (`publisher_id`, `publisher_name`, `input_date`, `last_update`) VALUES
(1, 'Wiley', '2007-11-29', '2007-11-29'),
(2, 'OReilly', '2007-11-29', '2007-11-29'),
(3, 'Apress', '2007-11-29', '2007-11-29'),
(4, 'Sams', '2007-11-29', '2007-11-29'),
(5, 'John Wiley', '2007-11-29', '2007-11-29'),
(6, 'Prentice Hall', '2007-11-29', '2007-11-29'),
(7, 'Libraries Unlimited', '2007-11-29', '2007-11-29'),
(8, 'Taylor & Francis Inc.', '2007-11-29', '2007-11-29'),
(9, 'Palgrave Macmillan', '2007-11-29', '2007-11-29'),
(10, 'Crown publishers', '2007-11-29', '2007-11-29'),
(11, 'Atlantic Monthly Press', '2007-11-29', '2007-11-29');

-- --------------------------------------------------------

--
-- Dumping data for table `mst_topic`
--

INSERT IGNORE INTO `mst_topic` (`topic_id`, `topic`, `input_date`, `last_update`) VALUES
(1, 'Programming', '2007-11-29', '2007-11-29'),
(2, 'Website', '2007-11-29', '2007-11-29'),
(3, 'Operating System', '2007-11-29', '2007-11-29'),
(4, 'Linux', '2007-11-29', '2007-11-29'),
(5, 'Computer', '2007-11-29', '2007-11-29'),
(6, 'Database', '2007-11-29', '2007-11-29'),
(7, 'RDBMS', '2007-11-29', '2007-11-29'),
(8, 'Open Source', '2007-11-29', '2007-11-29'),
(9, 'Project', '2007-11-29', '2007-11-29'),
(10, 'Design', '2007-11-29', '2007-11-29'),
(11, 'Information', '2007-11-29', '2007-11-29'),
(12, 'Organization', '2007-11-29', '2007-11-29'),
(13, 'Metadata', '2007-11-29', '2007-11-29'),
(14, 'Library', '2007-11-29', '2007-11-29'),
(15, 'Corruption', '2007-11-29', '2007-11-29'),
(16, 'Development', '2007-11-29', '2007-11-29'),
(17, 'Poverty', '2007-11-29', '2007-11-29');

-- --------------------------------------------------------
-- Expanded SLiMS Desktop Sample Data (Biblios, Items, OPAC Members M0001..M0006, Circulation, Visitors, Repository)
-- Safe & idempotent: uses INSERT IGNORE / conditional UPDATE
-- Member OPAC login password for M0001..M0006: 123456
-- Staff librarian account: pustakawan / pustakawan
-- --------------------------------------------------------

INSERT IGNORE INTO `mst_coll_type` (`coll_type_id`, `coll_type_name`, `input_date`, `last_update`) VALUES
(4, 'Jurnal / Serial', CURDATE(), CURDATE()),
(5, 'Karya Ilmiah / Skripsi', CURDATE(), CURDATE());

INSERT IGNORE INTO `mst_location` (`location_id`, `location_name`, `input_date`, `last_update`) VALUES
('RG', 'Ruang Referensi', CURDATE(), CURDATE()),
('DG', 'Ruang Baca Digital', CURDATE(), CURDATE());

INSERT IGNORE INTO `mst_supplier` (`supplier_id`, `supplier_name`, `address`, `postal_code`, `phone`, `contact`, `fax`, `account`, `e_mail`, `input_date`, `last_update`) VALUES
(1, 'Gramedia Pustaka Utama', 'Jl. Palmerah Barat No. 29-37, Jakarta', '10270', '021-53650110', 'Rina Hartati', '021-53698000', 'BCA-889012', 'distribusi@gramedia.example.id', CURDATE(), CURDATE()),
(2, 'Penerbit Erlangga', 'Jl. H. Baping Raya No. 100, Jakarta Timur', '13740', '021-8717006', 'Hendra Wijaya', '021-8717011', 'MDR-442100', 'sales@erlangga.example.id', CURDATE(), CURDATE()),
(3, 'Mizan Media Utama', 'Jl. Cinambo No. 135, Bandung', '40294', '022-7834310', 'Fajar Nugroho', '022-7834311', 'BNI-553201', 'order@mizan.example.id', CURDATE(), CURDATE());

UPDATE `mst_member_type`
SET `loan_limit` = 3, `loan_periode` = 7, `fine_each_day` = 1000, `last_update` = CURDATE()
WHERE `member_type_id` = 1;

INSERT IGNORE INTO `mst_member_type` (`member_type_id`, `member_type_name`, `loan_limit`, `loan_periode`, `enable_reserve`, `reserve_limit`, `member_periode`, `reborrow_limit`, `fine_each_day`, `grace_periode`, `input_date`, `last_update`) VALUES
(2, 'Mahasiswa / Dosen', 5, 14, 1, 3, 365, 2, 1000, 1, CURDATE(), CURDATE()),
(3, 'Pelajar', 2, 7, 1, 1, 365, 1, 500, 0, CURDATE(), CURDATE()),
(4, 'Tamu / Umum', 1, 3, 0, 0, 90, 0, 2000, 0, CURDATE(), CURDATE());

INSERT IGNORE INTO `mst_loan_rules` (`loan_rules_id`, `member_type_id`, `coll_type_id`, `gmd_id`, `loan_limit`, `loan_periode`, `reborrow_limit`, `fine_each_day`, `grace_periode`, `input_date`, `last_update`) VALUES
(1, 2, 1, 1, 2, 3, 0, 2000, 0, CURDATE(), CURDATE()),
(2, 2, 2, 1, 5, 14, 2, 1000, 1, CURDATE(), CURDATE());

INSERT IGNORE INTO `mst_visitor_room` (`id`, `name`, `unique_code`, `created_at`) VALUES
(1, 'Ruang Baca Utama', 'RU', NOW()),
(2, 'Ruang Diskusi & Multimedia', 'RD', NOW());

DELETE FROM `holiday` WHERE `holiday_dayname` = 'Sun' AND `holiday_date` IS NULL;
INSERT IGNORE INTO `holiday` (`holiday_dayname`, `holiday_date`, `description`) VALUES
('Sun', NULL, 'Libur Akhir Pekan (Minggu)'),
(DATE_FORMAT(CONCAT(YEAR(CURDATE()), '-12-25'), '%a'), CONCAT(YEAR(CURDATE()), '-12-25'), 'Hari Libur Nasional'),
(DATE_FORMAT(CONCAT(YEAR(CURDATE()) + 1, '-01-01'), '%a'), CONCAT(YEAR(CURDATE()) + 1, '-01-01'), 'Tahun Baru');

INSERT IGNORE INTO `mst_author` (`author_id`, `author_name`, `authority_type`, `input_date`, `last_update`) VALUES
(25, 'Hirata, Andrea', 'p', CURDATE(), CURDATE()),
(26, 'Toer, Pramoedya Ananta', 'p', CURDATE(), CURDATE()),
(27, 'Munir, Rinaldi', 'p', CURDATE(), CURDATE()),
(28, 'Basuki, Sulistyo', 'p', CURDATE(), CURDATE()),
(29, 'Asosiasi Informatika Nusantara', 'o', CURDATE(), CURDATE());

INSERT IGNORE INTO `mst_publisher` (`publisher_id`, `publisher_name`, `input_date`, `last_update`) VALUES
(12, 'Bentang Pustaka', CURDATE(), CURDATE()),
(13, 'Hasta Mitra', CURDATE(), CURDATE()),
(14, 'Informatika Bandung', CURDATE(), CURDATE()),
(15, 'Universitas Terbuka', CURDATE(), CURDATE());

INSERT IGNORE INTO `mst_place` (`place_id`, `place_name`, `input_date`, `last_update`) VALUES
(9, 'Yogyakarta', CURDATE(), CURDATE()),
(10, 'Jakarta', CURDATE(), CURDATE()),
(11, 'Bandung', CURDATE(), CURDATE());

INSERT IGNORE INTO `mst_topic` (`topic_id`, `topic`, `topic_type`, `classification`, `input_date`, `last_update`) VALUES
(18, 'Fiksi Indonesia', 't', '899.221', CURDATE(), CURDATE()),
(19, 'Algoritma & Python', 't', '005.133', CURDATE(), CURDATE()),
(20, 'Ilmu Perpustakaan', 't', '020', CURDATE(), CURDATE()),
(21, 'Teknologi Informasi', 't', '004', CURDATE(), CURDATE()),
(22, 'Pendidikan', 't', '370', CURDATE(), CURDATE());

INSERT IGNORE INTO `biblio` (`biblio_id`, `gmd_id`, `title`, `sor`, `edition`, `isbn_issn`, `publisher_id`, `publish_year`, `collation`, `series_title`, `call_number`, `language_id`, `source`, `publish_place_id`, `classification`, `notes`, `image`, `file_att`, `opac_hide`, `promoted`, `labels`, `frequency_id`, `content_type_id`, `media_type_id`, `carrier_type_id`, `input_date`, `last_update`, `uid`) VALUES
(16, 1, 'Laskar Pelangi', 'Andrea Hirata', 'Cet. 12', '9789793062792', 12, '2008', 'xxxiv, 529 hlm. ; 20 cm.', 'Tetralogi Laskar Pelangi', '899.221 Hir l', 'id', 'Pembelian', 9, '899.221', 'Novel inspiratif tentang persahabatan sepuluh anak di Pulau Belitung yang berjuang meraih cita-cita di tengah keterbatasan.', 'laskar_pelangi.jpg', NULL, 0, 1, 'a:1:{i:0;a:2:{i:0;s:14:"label-favorite";i:1;s:1:"1";}}', 0, 20, 7, 47, NOW(), NOW(), 1),
(17, 1, 'Bumi Manusia', 'Pramoedya Ananta Toer', 'Ed. Terbaru', '9789799731234', 13, '2005', 'xxii, 535 hlm. ; 21 cm.', 'Tetralogi Buru', '899.221 Toe b', 'id', 'Pembelian', 10, '899.221', 'Kisah Minke dan perjuangan intelektual pribumi pada masa pergerakan nasional awal abad ke-20.', 'bumi_manusia.jpg', NULL, 0, 1, 'a:1:{i:0;a:2:{i:0;s:14:"label-favorite";i:1;s:1:"1";}}', 0, 20, 7, 47, NOW(), NOW(), 1),
(18, 1, 'Algoritma dan Pemrograman dengan Python', 'Rinaldi Munir', 'Ed. Revisi', '9786237131458', 14, '2024', 'xiv, 412 hlm. : ilus. ; 24 cm.', NULL, '005.133 Mun a', 'id', 'Pembelian', 11, '005.133', 'Panduan terstruktur algoritma dasar, struktur data, rekursi, dan pemrograman berorientasi objek menggunakan Python 3. Dilengkapi lampiran PDF modul praktikum.', 'algoritma_python.jpg', 'panduan-algoritma-python.pdf', 0, 1, 'a:2:{i:0;a:2:{i:0;s:9:"label-new";i:1;s:1:"1";}i:1;a:2:{i:0;s:16:"label-multimedia";i:1;s:1:"1";}}', 0, 20, 7, 47, NOW(), NOW(), 1),
(19, 1, 'Pengantar Ilmu Perpustakaan Modern', 'Sulistyo Basuki', 'Ed. 2', '9789790118904', 15, '2022', 'xii, 360 hlm. ; 23 cm.', NULL, '020 Bas p', 'id', 'Hibah', 10, '020', 'Referensi pengatalogan AACR2, RDA, klasifikasi DDC, layanan sirkulasi, dan otomasi perpustakaan berbasis SLiMS.', 'ilmu_perpustakaan.jpg', NULL, 0, 0, 'a:1:{i:0;a:2:{i:0;s:9:"label-new";i:1;s:1:"1";}}', 0, 20, 7, 47, NOW(), NOW(), 1),
(20, 1, 'Jurnal Teknologi Informasi Nusantara', 'Asosiasi Informatika Nusantara', 'Vol. 12', '2549-8871', 14, '2026', '84 hlm. : ilus. ; 28 cm.', 'Terbitan Berkala', '004.05 Aso j', 'id', 'Langganan', 11, '004', 'Terbitan berkala triwulanan mengenai sistem informasi perpustakaan, kecerdasan buatan, dan arsip digital.', 'jurnal_ti.jpg', NULL, 0, 0, NULL, 6, 20, 7, 47, NOW(), NOW(), 1),
(21, 1, 'Arsip Internal Kurasi Koleksi (Tersembunyi di OPAC)', 'Admin Perpustakaan', 'Ed. Internal', '0000000000000', 15, '2026', '50 hlm.', NULL, '025.2 Adm a', 'id', 'Internal', 10, '025.2', 'Judul ini sengaja diset opac_hide=1 untuk menguji fitur penyembunyian katalog dari OPAC publik.', NULL, NULL, 1, 0, NULL, 0, 20, 7, 47, NOW(), NOW(), 1);

UPDATE `biblio` SET `promoted` = 1, `labels` = 'a:1:{i:0;a:2:{i:0;s:16:"label-multimedia";i:1;s:1:"1";}}' WHERE `biblio_id` = 4;

INSERT IGNORE INTO `biblio_author` (`biblio_id`, `author_id`, `level`) VALUES
(16, 25, 1),
(17, 26, 1),
(18, 27, 1),
(19, 28, 1),
(20, 29, 1);

INSERT IGNORE INTO `biblio_topic` (`biblio_id`, `topic_id`, `level`) VALUES
(16, 18, 1),
(16, 22, 2),
(17, 18, 1),
(18, 1, 1),
(18, 19, 2),
(19, 14, 1),
(19, 20, 2),
(20, 21, 1);

INSERT IGNORE INTO `biblio_relation` (`biblio_id`, `rel_biblio_id`, `rel_type`) VALUES
(16, 17, 1),
(18, 4, 1);

INSERT IGNORE INTO `item` (`item_id`, `biblio_id`, `call_number`, `coll_type_id`, `item_code`, `inventory_code`, `received_date`, `supplier_id`, `order_no`, `location_id`, `order_date`, `item_status_id`, `site`, `source`, `invoice`, `price`, `price_currency`, `invoice_date`, `input_date`, `last_update`, `uid`) VALUES
(11, 1, '005.13/3-22 Jan p', 2, 'B00011', 'INV/B00011', CURDATE(), '1', 'PO-001', 'SL', CURDATE(), '0', 'Rak A1', 1, 'INV-101', 250000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(12, 3, '005.75/85-22 Kof d', 2, 'B00012', 'INV/B00012', CURDATE(), '1', 'PO-001', 'SL', CURDATE(), '0', 'Rak A1', 1, 'INV-101', 320000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(13, 5, '005.1-22 Fog p', 2, 'B00013', 'INV/B00013', CURDATE(), '1', 'PO-001', 'SL', CURDATE(), '0', 'Rak A1', 1, 'INV-101', 280000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(14, 7, '005.7/2-21 Leo w', 2, 'B00014', 'INV/B00014', CURDATE(), '2', 'PO-002', 'SL', CURDATE(), '0', 'Rak A2', 1, 'INV-102', 310000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(15, 9, '025-22 Tay o', 1, 'B00015', 'INV/B00015', CURDATE(), '2', 'PO-002', 'RG', CURDATE(), 'NL', 'Rak Referensi 1', 1, 'INV-102', 410000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(16, 10, '025.1-22 Stu l', 1, 'B00016', 'INV/B00016', CURDATE(), '2', 'PO-002', 'RG', CURDATE(), '0', 'Rak Referensi 1', 1, 'INV-102', 450000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(17, 11, '006.7-22 Mor i', 2, 'B00017', 'INV/B00017', CURDATE(), '1', 'PO-003', 'SL', CURDATE(), '0', 'Rak A2', 1, 'INV-103', 340000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(18, 16, '899.221 Hir l', 3, 'B00018', 'INV/B00018', CURDATE(), '3', 'PO-004', 'SL', CURDATE(), '0', 'Rak Fiksi 1', 1, 'INV-104', 95000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(19, 16, '899.221 Hir l', 3, 'B00019', 'INV/B00019', CURDATE(), '3', 'PO-004', 'SL', CURDATE(), '0', 'Rak Fiksi 1', 1, 'INV-104', 95000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(20, 16, '899.221 Hir l', 3, 'B00020', 'INV/B00020', CURDATE(), '3', 'PO-004', 'SL', CURDATE(), 'R', 'Perbaikan', 1, 'INV-104', 95000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(21, 17, '899.221 Toe b', 3, 'B00021', 'INV/B00021', CURDATE(), '3', 'PO-004', 'SL', CURDATE(), '0', 'Rak Fiksi 1', 1, 'INV-104', 135000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(22, 17, '899.221 Toe b', 3, 'B00022', 'INV/B00022', CURDATE(), '3', 'PO-004', 'SL', CURDATE(), '0', 'Rak Fiksi 1', 1, 'INV-104', 135000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(23, 18, '005.133 Mun a', 2, 'B00023', 'INV/B00023', CURDATE(), '2', 'PO-005', 'SL', CURDATE(), '0', 'Rak Komputer 1', 1, 'INV-105', 145000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(24, 18, '005.133 Mun a', 2, 'B00024', 'INV/B00024', CURDATE(), '2', 'PO-005', 'SL', CURDATE(), '0', 'Rak Komputer 1', 1, 'INV-105', 145000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(25, 18, '005.133 Mun a', 2, 'B00025', 'INV/B00025', CURDATE(), '2', 'PO-005', 'DG', CURDATE(), '0', 'Rak Digital', 1, 'INV-105', 145000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(26, 19, '020 Bas p', 2, 'B00026', 'INV/B00026', CURDATE(), '2', 'PO-005', 'SL', CURDATE(), '0', 'Rak Referensi 2', 2, 'HIBAH-01', 110000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(27, 19, '020 Bas p', 2, 'B00027', 'INV/B00027', CURDATE(), '2', 'PO-005', 'SL', CURDATE(), '0', 'Rak Referensi 2', 2, 'HIBAH-01', 110000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(28, 20, '004.05 Aso j', 4, 'B00028', 'INV/B00028', CURDATE(), '2', 'PO-006', 'RG', CURDATE(), 'NL', 'Rak Jurnal', 1, 'SUB-01', 75000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(29, 20, '004.05 Aso j', 4, 'B00029', 'INV/B00029', CURDATE(), '2', 'PO-006', 'SL', CURDATE(), '0', 'Rak Jurnal', 1, 'SUB-01', 75000, 'Rupiah', CURDATE(), NOW(), NOW(), 1),
(30, 21, '025.2 Adm a', 1, 'B00030', 'INV/B00030', CURDATE(), '1', 'INT-01', 'RG', CURDATE(), 'NL', 'Ruang Pengolahan', 2, '', 0, 'Rupiah', CURDATE(), NOW(), NOW(), 1);

INSERT IGNORE INTO `files` (`file_id`, `file_title`, `file_name`, `file_url`, `file_dir`, `mime_type`, `file_desc`, `file_key`, `uploader_id`, `input_date`, `last_update`) VALUES
(1, 'The Cathedral and the Bazaar (E-Book PDF)', 'cathedral-bazaar.pdf', NULL, '', 'application/pdf', 'Dokumen contoh PDF untuk menguji fitur PDF Viewer & unduhan lampiran di SLiMS Desktop.', NULL, 1, NOW(), NOW()),
(2, 'Modul Praktikum Algoritma dan Pemrograman Python', 'panduan-algoritma-python.pdf', NULL, '', 'application/pdf', 'Modul praktikum Python 3 siap baca langsung di browser OPAC.', NULL, 1, NOW(), NOW());

DELETE FROM `biblio_attachment` WHERE (`biblio_id` = 4 AND `file_id` = 1) OR (`biblio_id` = 18 AND `file_id` = 2);
INSERT INTO `biblio_attachment` (`biblio_id`, `file_id`, `placement`, `access_type`, `access_limit`) VALUES
(4, 1, 'embed', 'public', NULL),
(18, 2, 'popup', 'public', NULL);

-- Library Members (M0001..M0006 — OPAC password is '123456'; M0001..M0004 are active & ready for OPAC login)
INSERT IGNORE INTO `member` (`member_id`, `member_name`, `gender`, `birth_date`, `member_type_id`, `member_address`, `member_mail_address`, `member_email`, `postal_code`, `inst_name`, `is_new`, `member_image`, `pin`, `member_phone`, `member_since_date`, `register_date`, `expire_date`, `member_notes`, `is_pending`, `mpasswd`, `input_date`, `last_update`) VALUES
('M0001', 'Budi Santoso', 1, '2001-04-12', 2, 'Jl. Merdeka No. 15, Bandung', 'Jl. Merdeka No. 15, Bandung', 'budi.santoso@example.id', '40111', 'Fakultas Teknik Informatika', 0, 'member_m0001.png', '110011', '081234560001', DATE_SUB(CURDATE(), INTERVAL 180 DAY), DATE_SUB(CURDATE(), INTERVAL 180 DAY), DATE_ADD(CURDATE(), INTERVAL 365 DAY), 'Anggota aktif dengan pinjaman berjalan dan tunggakan denda contoh.', 0, '$2y$10$PuzSx2Qw.EhAUBDfC9iU8OJ6jX9VdAhiZF.MIRfQaKYgLJO2r6lU6', CURDATE(), CURDATE()),
('M0002', 'Siti Rahmawati', 0, '2002-08-24', 2, 'Jl. Diponegoro No. 42, Yogyakarta', 'Jl. Diponegoro No. 42, Yogyakarta', 'siti.rahma@example.id', '55221', 'Fakultas Ilmu Budaya', 0, 'member_m0002.png', '220022', '081234560002', DATE_SUB(CURDATE(), INTERVAL 120 DAY), DATE_SUB(CURDATE(), INTERVAL 120 DAY), DATE_ADD(CURDATE(), INTERVAL 365 DAY), 'Anggota aktif rajin meminjam koleksi fiksi dan referensi.', 0, '$2y$10$PuzSx2Qw.EhAUBDfC9iU8OJ6jX9VdAhiZF.MIRfQaKYgLJO2r6lU6', CURDATE(), CURDATE()),
('M0003', 'Andi Wijaya', 1, '2008-01-19', 3, 'Jl. Ahmad Yani No. 88, Surabaya', 'Jl. Ahmad Yani No. 88, Surabaya', 'andi.wijaya@example.id', '60234', 'SMA Negeri 1 Harapan', 1, 'member_m0003.png', '330033', '081234560003', DATE_SUB(CURDATE(), INTERVAL 30 DAY), DATE_SUB(CURDATE(), INTERVAL 30 DAY), DATE_ADD(CURDATE(), INTERVAL 365 DAY), 'Anggota bersih tanpa pinjaman aktif — siap dipakai uji peminjaman baru.', 0, '$2y$10$PuzSx2Qw.EhAUBDfC9iU8OJ6jX9VdAhiZF.MIRfQaKYgLJO2r6lU6', CURDATE(), CURDATE()),
('M0004', 'Dewi Lestari', 0, '1999-11-03', 1, 'Jl. Sudirman Kav. 10, Jakarta', 'Jl. Sudirman Kav. 10, Jakarta', 'dewi.lestari@example.id', '10270', 'Komunitas Literasi Nusantara', 0, 'member_m0004.png', '440044', '081234560004', DATE_SUB(CURDATE(), INTERVAL 90 DAY), DATE_SUB(CURDATE(), INTERVAL 90 DAY), DATE_ADD(CURDATE(), INTERVAL 365 DAY), 'Memiliki reservasi aktif dan daftar bookmark favorit di OPAC.', 0, '$2y$10$PuzSx2Qw.EhAUBDfC9iU8OJ6jX9VdAhiZF.MIRfQaKYgLJO2r6lU6', CURDATE(), CURDATE()),
('M0005', 'Rizky Pratama', 1, '1995-06-15', 4, 'Jl. Gatot Subroto No. 7, Semarang', 'Jl. Gatot Subroto No. 7, Semarang', 'rizky.pratama@example.id', '50132', 'Umum', 0, 'member_m0005.png', '550055', '081234560005', DATE_SUB(CURDATE(), INTERVAL 150 DAY), DATE_SUB(CURDATE(), INTERVAL 150 DAY), DATE_SUB(CURDATE(), INTERVAL 30 DAY), 'Keanggotaan sudah kadaluarsa (untuk uji validasi perpanjangan anggota di sirkulasi).', 0, '$2y$10$PuzSx2Qw.EhAUBDfC9iU8OJ6jX9VdAhiZF.MIRfQaKYgLJO2r6lU6', CURDATE(), CURDATE()),
('M0006', 'Nadia Kusuma', 0, '2003-03-28', 2, 'Jl. Asia Afrika No. 19, Bandung', 'Jl. Asia Afrika No. 19, Bandung', 'nadia.kusuma@example.id', '40112', 'Fakultas Ekonomi', 1, 'member_m0006.png', '660066', '081234560006', CURDATE(), CURDATE(), DATE_ADD(CURDATE(), INTERVAL 365 DAY), 'Status keanggotaan pending (untuk uji aktivasi anggota).', 1, '$2y$10$PuzSx2Qw.EhAUBDfC9iU8OJ6jX9VdAhiZF.MIRfQaKYgLJO2r6lU6', CURDATE(), CURDATE());

UPDATE `member`
SET `mpasswd` = '$2y$10$PuzSx2Qw.EhAUBDfC9iU8OJ6jX9VdAhiZF.MIRfQaKYgLJO2r6lU6'
WHERE `member_id` IN ('M0001','M0002','M0003','M0004','M0005','M0006')
  AND (`mpasswd` IS NULL OR `mpasswd` = '');

INSERT IGNORE INTO `user` (`user_id`, `username`, `realname`, `passwd`, `email`, `user_type`, `groups`, `input_date`, `last_update`) VALUES
(2, 'pustakawan', 'Staf Pustakawan', '$2y$10$.Y/OAUTS.NCYTcF5rA0Uqe0uezZKSzhaz8rvYKFstipTdjpsWhyC.', 'pustakawan@example.id', 1, 'a:1:{i:0;s:1:"1";}', CURDATE(), CURDATE());

INSERT IGNORE INTO `loan` (`loan_id`, `item_code`, `member_id`, `loan_date`, `due_date`, `renewed`, `loan_rules_id`, `actual`, `is_lent`, `is_return`, `return_date`, `input_date`, `last_update`, `uid`) VALUES
(1, 'B00001', 'M0001', DATE_SUB(CURDATE(), INTERVAL 2 DAY), DATE_ADD(CURDATE(), INTERVAL 12 DAY), 0, 0, NULL, 1, 0, NULL, NOW(), NOW(), 1),
(2, 'B00007', 'M0002', DATE_SUB(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 11 DAY), 1, 0, NULL, 1, 0, NULL, NOW(), NOW(), 1),
(3, 'B00002', 'M0001', DATE_SUB(CURDATE(), INTERVAL 19 DAY), DATE_SUB(CURDATE(), INTERVAL 5 DAY), 0, 0, NULL, 1, 0, NULL, NOW(), NOW(), 1),
(4, 'B00009', 'M0004', DATE_SUB(CURDATE(), INTERVAL 10 DAY), DATE_SUB(CURDATE(), INTERVAL 3 DAY), 0, 0, NULL, 1, 0, NULL, NOW(), NOW(), 1),
(5, 'B00018', 'M0002', DATE_SUB(CURDATE(), INTERVAL 25 DAY), DATE_SUB(CURDATE(), INTERVAL 11 DAY), 0, 0, DATE_SUB(CURDATE(), INTERVAL 12 DAY), 1, 1, DATE_SUB(CURDATE(), INTERVAL 12 DAY), DATE_SUB(NOW(), INTERVAL 25 DAY), DATE_SUB(NOW(), INTERVAL 12 DAY), 1),
(6, 'B00021', 'M0003', DATE_SUB(CURDATE(), INTERVAL 18 DAY), DATE_SUB(CURDATE(), INTERVAL 11 DAY), 0, 0, DATE_SUB(CURDATE(), INTERVAL 11 DAY), 1, 1, DATE_SUB(CURDATE(), INTERVAL 11 DAY), DATE_SUB(NOW(), INTERVAL 18 DAY), DATE_SUB(NOW(), INTERVAL 11 DAY), 1),
(7, 'B00023', 'M0001', DATE_SUB(CURDATE(), INTERVAL 28 DAY), DATE_SUB(CURDATE(), INTERVAL 14 DAY), 0, 0, DATE_SUB(CURDATE(), INTERVAL 9 DAY), 1, 1, DATE_SUB(CURDATE(), INTERVAL 9 DAY), DATE_SUB(NOW(), INTERVAL 28 DAY), DATE_SUB(NOW(), INTERVAL 9 DAY), 1),
(8, 'B00026', 'M0004', DATE_SUB(CURDATE(), INTERVAL 14 DAY), DATE_SUB(CURDATE(), INTERVAL 7 DAY), 0, 0, DATE_SUB(CURDATE(), INTERVAL 6 DAY), 1, 1, DATE_SUB(CURDATE(), INTERVAL 6 DAY), DATE_SUB(NOW(), INTERVAL 14 DAY), DATE_SUB(NOW(), INTERVAL 6 DAY), 1);

INSERT IGNORE INTO `loan_history` (`loan_id`, `item_code`, `biblio_id`, `title`, `call_number`, `classification`, `gmd_name`, `language_name`, `location_name`, `collection_type_name`, `member_id`, `member_name`, `member_type_name`, `loan_date`, `due_date`, `renewed`, `is_lent`, `is_return`, `return_date`, `input_date`, `last_update`) VALUES
(1, 'B00001', 8, 'Ajax : creating Web pages with asynchronous JavaScript and XML', '006.7/86-22 Woy a', '006.7/86 22', 'Text', 'English', 'My Library', 'Reference', 'M0001', 'Budi Santoso', 'Mahasiswa / Dosen', DATE_SUB(CURDATE(), INTERVAL 2 DAY), DATE_ADD(CURDATE(), INTERVAL 12 DAY), 0, 1, 0, NULL, NOW(), NOW()),
(2, 'B00007', 4, 'Cathedral and the Bazaar: Musings on Linux and Open Source by an Accidental Revolutionary', '005.4/3222 Ray c', '005.4/32 22', 'Text', 'English', 'My Library', 'Reference', 'M0002', 'Siti Rahmawati', 'Mahasiswa / Dosen', DATE_SUB(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 11 DAY), 1, 1, 0, NULL, NOW(), NOW()),
(3, 'B00002', 6, 'PostgreSQL : a comprehensive guide to building, programming, and administering PostgreSQL databases', '005.75/85-22 Kor p', '005.75/85 22', 'Text', 'English', 'My Library', 'Reference', 'M0001', 'Budi Santoso', 'Mahasiswa / Dosen', DATE_SUB(CURDATE(), INTERVAL 19 DAY), DATE_SUB(CURDATE(), INTERVAL 5 DAY), 0, 1, 0, NULL, NOW(), NOW()),
(4, 'B00009', 2, 'Linux In a Nutshell', '005.4/32-22 Ell l', '005.4/32 22', 'Text', 'English', 'My Library', 'Reference', 'M0004', 'Dewi Lestari', 'Standard', DATE_SUB(CURDATE(), INTERVAL 10 DAY), DATE_SUB(CURDATE(), INTERVAL 3 DAY), 0, 1, 0, NULL, NOW(), NOW()),
(5, 'B00018', 16, 'Laskar Pelangi', '899.221 Hir l', '899.221', 'Text', 'Indonesia', 'My Library', 'Fiction', 'M0002', 'Siti Rahmawati', 'Mahasiswa / Dosen', DATE_SUB(CURDATE(), INTERVAL 25 DAY), DATE_SUB(CURDATE(), INTERVAL 11 DAY), 0, 1, 1, DATE_SUB(CURDATE(), INTERVAL 12 DAY), DATE_SUB(NOW(), INTERVAL 25 DAY), DATE_SUB(NOW(), INTERVAL 12 DAY)),
(6, 'B00021', 17, 'Bumi Manusia', '899.221 Toe b', '899.221', 'Text', 'Indonesia', 'My Library', 'Fiction', 'M0003', 'Andi Wijaya', 'Pelajar', DATE_SUB(CURDATE(), INTERVAL 18 DAY), DATE_SUB(CURDATE(), INTERVAL 11 DAY), 0, 1, 1, DATE_SUB(CURDATE(), INTERVAL 11 DAY), DATE_SUB(NOW(), INTERVAL 18 DAY), DATE_SUB(NOW(), INTERVAL 11 DAY)),
(7, 'B00023', 18, 'Algoritma dan Pemrograman dengan Python', '005.133 Mun a', '005.133', 'Text', 'Indonesia', 'My Library', 'Textbook', 'M0001', 'Budi Santoso', 'Mahasiswa / Dosen', DATE_SUB(CURDATE(), INTERVAL 28 DAY), DATE_SUB(CURDATE(), INTERVAL 14 DAY), 0, 1, 1, DATE_SUB(CURDATE(), INTERVAL 9 DAY), DATE_SUB(NOW(), INTERVAL 28 DAY), DATE_SUB(NOW(), INTERVAL 9 DAY)),
(8, 'B00026', 19, 'Pengantar Ilmu Perpustakaan Modern', '020 Bas p', '020', 'Text', 'Indonesia', 'My Library', 'Textbook', 'M0004', 'Dewi Lestari', 'Standard', DATE_SUB(CURDATE(), INTERVAL 14 DAY), DATE_SUB(CURDATE(), INTERVAL 7 DAY), 0, 1, 1, DATE_SUB(CURDATE(), INTERVAL 6 DAY), DATE_SUB(NOW(), INTERVAL 14 DAY), DATE_SUB(NOW(), INTERVAL 6 DAY));

INSERT IGNORE INTO `fines` (`fines_id`, `fines_date`, `member_id`, `debet`, `credit`, `description`) VALUES
(1, DATE_SUB(CURDATE(), INTERVAL 9 DAY), 'M0001', 5000, 2000, 'Denda keterlambatan pengembalian B00023 (dibayar sebagian Rp 2.000)'),
(2, DATE_SUB(CURDATE(), INTERVAL 6 DAY), 'M0004', 1000, 1000, 'Denda keterlambatan 1 hari B00026 (Lunas)');

INSERT IGNORE INTO `reserve` (`reserve_id`, `member_id`, `biblio_id`, `item_code`, `reserve_date`) VALUES
(1, 'M0004', 8, 'B00001', NOW()),
(2, 'M0003', 4, 'B00007', NOW());

INSERT IGNORE INTO `visitor_count` (`visitor_id`, `member_id`, `member_name`, `institution`, `room_code`, `checkin_date`) VALUES
(1, 'M0001', 'Budi Santoso', 'Fakultas Teknik Informatika', 'RU', DATE_SUB(NOW(), INTERVAL 6 DAY)),
(2, 'M0002', 'Siti Rahmawati', 'Fakultas Ilmu Budaya', 'RU', DATE_SUB(NOW(), INTERVAL 5 DAY)),
(3, NULL, 'Bagus Setiawan (Tamu)', 'SMK Negeri 2', 'RD', DATE_SUB(NOW(), INTERVAL 4 DAY)),
(4, 'M0003', 'Andi Wijaya', 'SMA Negeri 1 Harapan', 'RU', DATE_SUB(NOW(), INTERVAL 3 DAY)),
(5, 'M0004', 'Dewi Lestari', 'Komunitas Literasi Nusantara', 'RD', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(6, 'M0001', 'Budi Santoso', 'Fakultas Teknik Informatika', 'RU', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(7, 'M0002', 'Siti Rahmawati', 'Fakultas Ilmu Budaya', 'RU', NOW()),
(8, NULL, 'Putri Anggraini (Tamu)', 'Umum', 'RD', NOW());

INSERT IGNORE INTO `serial` (`serial_id`, `date_start`, `date_end`, `period`, `notes`, `biblio_id`, `gmd_id`, `input_date`, `last_update`) VALUES
(1, DATE_SUB(CURDATE(), INTERVAL 180 DAY), DATE_ADD(CURDATE(), INTERVAL 185 DAY), 'Triwulanan (Quarterly)', 'Langganan aktif tahun berjalan untuk Jurnal Teknologi Informasi Nusantara.', 20, 1, CURDATE(), CURDATE());

INSERT IGNORE INTO `kardex` (`kardex_id`, `date_expected`, `date_received`, `seq_number`, `notes`, `serial_id`, `input_date`, `last_update`) VALUES
(1, DATE_SUB(CURDATE(), INTERVAL 180 DAY), DATE_SUB(CURDATE(), INTERVAL 178 DAY), 'Vol. 12 No. 1', 'Diterima kondisi baik', 1, CURDATE(), CURDATE()),
(2, DATE_SUB(CURDATE(), INTERVAL 90 DAY), DATE_SUB(CURDATE(), INTERVAL 89 DAY), 'Vol. 12 No. 2', 'Diterima kondisi baik', 1, CURDATE(), CURDATE()),
(3, CURDATE(), CURDATE(), 'Vol. 12 No. 3', 'Edisi terbaru tersedia di rak jurnal', 1, CURDATE(), CURDATE()),
(4, DATE_ADD(CURDATE(), INTERVAL 90 DAY), NULL, 'Vol. 12 No. 4', 'Menunggu terbit triwulan berikutnya', 1, CURDATE(), CURDATE());

INSERT IGNORE INTO `content` (`content_id`, `content_title`, `content_desc`, `content_path`, `is_news`, `is_draft`, `publish_date`, `input_date`, `last_update`, `content_ownpage`) VALUES
(9, 'Selamat Datang di SLiMS Desktop', '<p>Perpustakaan kini dilengkapi koleksi buku cetak, jurnal berkala, serta dokumen digital PDF yang dapat dibaca langsung melalui katalog OPAC.</p><p>Gunakan kartu anggota atau ID anggota (<strong>M0001</strong> s.d. <strong>M0004</strong>) untuk peminjaman di meja sirkulasi maupun login Member Area dengan kata sandi awal <code>123456</code>.</p>', 'news-welcome', 1, 0, CURDATE(), NOW(), NOW(), '1'),
(10, 'Penambahan Koleksi Pemrograman & Sastra Indonesia', '<p>Koleksi baru seperti <em>Algoritma dan Pemrograman dengan Python</em> (beserta modul PDF) serta karya sastra klasik Indonesia kini sudah tersedia untuk dipinjam.</p>', 'news-koleksi', 1, 0, DATE_SUB(CURDATE(), INTERVAL 2 DAY), NOW(), NOW(), '1');

INSERT IGNORE INTO `comment` (`comment_id`, `biblio_id`, `member_id`, `comment`, `input_date`, `last_update`) VALUES
(1, 16, 'M0002', 'Novel yang sangat menginspirasi dan wajib dibaca oleh pelajar maupun mahasiswa.', NOW(), NOW()),
(2, 18, 'M0001', 'Penjelasan algoritmanya runtut, sangat terbantu juga dengan lampiran modul PDF-nya.', NOW(), NOW()),
(3, 4, 'M0004', 'Klasik wajib untuk memahami budaya pengembangan perangkat lunak open source.', NOW(), NOW());

INSERT IGNORE INTO `biblio_mark` (`id`, `member_id`, `biblio_id`, `created_at`) VALUES
('bmark-m0004-16', 'M0004', 16, NOW()),
('bmark-m0004-18', 'M0004', 18, NOW()),
('bmark-m0001-04', 'M0001', 4, NOW());

INSERT INTO `setting` (`setting_name`, `setting_value`) VALUES
('enable_promote_titles', 'b:1;'),
('allow_file_download', 'b:1;')
ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);

