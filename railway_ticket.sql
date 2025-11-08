-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 07, 2025 at 01:26 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `railway_ticket`
--

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `admin_id` int(11) NOT NULL,
  `username` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`admin_id`, `username`, `password`) VALUES
(1, 'admin', '$2y$10$qaHGIDspY0cZSWWiAYxUk.a4DJOuJt6MSYk1QiB4hst6fxjHj1.Je');

-- --------------------------------------------------------

--
-- Table structure for table `bookings`
--

CREATE TABLE `bookings` (
  `booking_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `pnr_number` varchar(15) NOT NULL,
  `train_id` int(11) NOT NULL,
  `journey_date` date NOT NULL,
  `journey_type` enum('Single','Return') NOT NULL DEFAULT 'Single',
  `return_date` date DEFAULT NULL,
  `class_booked` varchar(10) NOT NULL,
  `quota_booked_id` int(11) NOT NULL,
  `status` enum('Confirmed','Cancelled') NOT NULL DEFAULT 'Confirmed',
  `travel_insurance` tinyint(1) DEFAULT 0,
  `assured_flex` tinyint(1) DEFAULT 0,
  `final_fare` decimal(10,2) NOT NULL,
  `payment_method` varchar(50) DEFAULT 'UPI',
  `booking_time` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `cancellation_history`
--

CREATE TABLE `cancellation_history` (
  `cancel_id` int(11) NOT NULL,
  `booking_id` int(11) NOT NULL,
  `cancel_time` timestamp NOT NULL DEFAULT current_timestamp(),
  `refund_amount` decimal(10,2) NOT NULL,
  `cancellation_fee` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `coach_types`
--

CREATE TABLE `coach_types` (
  `coach_type_id` int(11) NOT NULL,
  `coach_code_prefix` varchar(10) NOT NULL COMMENT 'e.g., S, M, B, A, H',
  `coach_full_name` varchar(100) NOT NULL,
  `class_code` varchar(10) NOT NULL COMMENT 'FK to fare_rules(class_code) for pricing',
  `capacity` int(11) NOT NULL COMMENT 'Max seats/berths in this coach type'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `coach_types`
--

INSERT INTO `coach_types` (`coach_type_id`, `coach_code_prefix`, `coach_full_name`, `class_code`, `capacity`) VALUES
(1, 'S', 'Sleeper Class (Non-AC)', 'SL', 72),
(2, 'M', '3rd AC Economy (AC 3-Tier Eco)', '3A', 83),
(3, 'B', '3rd AC (AC 3-Tier)', '3A', 64),
(4, 'A', '2nd AC (AC 2-Tier)', '2A', 48),
(5, 'H', '1st AC (AC 1-Tier)', '1A', 24),
(6, 'D', '2nd Sitting (Non-AC)', '2S', 108);

-- --------------------------------------------------------

--
-- Table structure for table `fare_rules`
--

CREATE TABLE `fare_rules` (
  `class_id` int(11) NOT NULL,
  `class_code` varchar(10) NOT NULL,
  `class_name` varchar(100) NOT NULL,
  `min_distance_km` int(11) NOT NULL,
  `base_fare_at_min_dist` decimal(10,2) NOT NULL,
  `rate_per_km_after_min` decimal(5,2) NOT NULL,
  `reservation_fee` decimal(10,2) NOT NULL,
  `superfast_charge` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `fare_rules`
--

INSERT INTO `fare_rules` (`class_id`, `class_code`, `class_name`, `min_distance_km`, `base_fare_at_min_dist`, `rate_per_km_after_min`, `reservation_fee`, `superfast_charge`) VALUES
(1, '2S', 'Second Sitting (Non-AC)', 50, 30.00, 0.40, 15.00, 15.00),
(2, 'SL', 'Sleeper Class (Non-AC)', 200, 124.00, 0.45, 20.00, 30.00),
(3, 'CC', 'AC Chair Car', 150, 211.00, 0.65, 40.00, 45.00),
(4, '3A', 'AC 3 Tier', 300, 470.00, 0.70, 40.00, 45.00),
(5, '1A', 'AC 1 Tier', 100, 232.00, 1.50, 50.00, 45.00),
(6, '2A', 'AC 2 Tier', 150, 350.00, 1.00, 40.00, 45.00),
(7, 'EC', 'Executive Class', 0, 0.00, 2.00, 60.00, 75.00);

-- --------------------------------------------------------

--
-- Table structure for table `passengers`
--

CREATE TABLE `passengers` (
  `passenger_id` int(11) NOT NULL,
  `booking_id` int(11) NOT NULL,
  `full_name` varchar(255) NOT NULL,
  `age` int(11) NOT NULL,
  `gender` enum('Male','Female','Others') NOT NULL,
  `quota_used_id` int(11) NOT NULL,
  `fare_paid` decimal(10,2) NOT NULL,
  `seat_number` varchar(10) DEFAULT NULL,
  `berth_preference` enum('Lower','Middle','Upper','Side Lower','Side Upper','Any') DEFAULT 'Any'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `quota_fares`
--

CREATE TABLE `quota_fares` (
  `id` int(11) NOT NULL,
  `quota_name` varchar(50) NOT NULL,
  `percentage` decimal(5,2) NOT NULL,
  `description` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quota_fares`
--

INSERT INTO `quota_fares` (`id`, `quota_name`, `percentage`, `description`) VALUES
(1, 'General', 0.00, 'Adult and physical fit. No discount in price of ticket - Seat allocation will based on system Preferd seat will be book.'),
(2, 'Ladies', 0.00, 'Lower Berths will be Preferd or booking in Ladies Coach.'),
(3, 'Senior Citizen', -50.00, 'Age 60+. Compulsory allocate Lower Berth-Charge of ticket will be 50% less of Total Amount.'),
(4, 'Child (Under 12)', -50.00, 'Seat is there so full charge Else if Seat is not allocate but booking will be done so 50% less on Total Amount.'),
(5, 'Person With Disability', -50.00, 'Compulsory allocate Lower Berth-Charge of ticket will be 50% less of Total Amount.'),
(6, 'Tatkal', 30.00, 'Booking will be done Before 24 Hours and ticket price is Total Price of Ticket + 30% more = Tatkal Ticket Price.'),
(7, 'Premium Tatkal', 80.00, 'Booking will be done Before 24 Hours and ticket price is Total Price of Ticket + 80% more = Tatkal Ticket Price.');

-- --------------------------------------------------------

--
-- Table structure for table `stations`
--

CREATE TABLE `stations` (
  `station_id` int(11) NOT NULL,
  `station_code` varchar(10) NOT NULL,
  `station_name` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `stations`
--

INSERT INTO `stations` (`station_id`, `station_code`, `station_name`) VALUES
(1, 'NDLS', 'New Delhi'),
(2, 'NZM', 'Hazrat Nizamuddin'),
(3, 'ANVT', 'Anand Vihar Terminal'),
(4, 'DLI', 'Delhi Junction'),
(5, 'DEC', 'Delhi Cantonment'),
(6, 'SNP', 'Sonipat'),
(7, 'PNP', 'Panipat'),
(8, 'KUN', 'Karnal'),
(9, 'UMB', 'Ambala Cantt'),
(10, 'CDG', 'Chandigarh'),
(11, 'SRE', 'Saharanpur'),
(12, 'HRW', 'Haridwar'),
(13, 'RK', 'Roorkee'),
(14, 'MB', 'Moradabad'),
(15, 'BE', 'Bareilly'),
(16, 'LKO', 'Lucknow'),
(17, 'CNB', 'Kanpur Central'),
(18, 'MTJ', 'Mathura'),
(19, 'AGC', 'Agra Cantt'),
(20, 'GWL', 'Gwalior'),
(21, 'JHS', 'Jhansi'),
(22, 'BINA', 'Bina Junction'),
(23, 'KOTA', 'Kota Junction'),
(24, 'ST', 'Surat'),
(25, 'BRC', 'Vadodara'),
(26, 'ADI', 'Ahmedabad'),
(27, 'ANND', 'Anand'),
(28, 'BVI', 'Borivali'),
(29, 'DDR', 'Dadar'),
(30, 'BCT', 'Mumbai Central'),
(31, 'CSMT', 'Mumbai CST'),
(32, 'BDTS', 'Bandra Terminus'),
(33, 'LTT', 'Lokmanya Tilak Terminus'),
(34, 'KYN', 'Kalyan Junction'),
(35, 'TNA', 'Thane'),
(36, 'PUNE', 'Pune Junction'),
(37, 'LNL', 'Lonavala'),
(38, 'KOP', 'Kolhapur'),
(39, 'SNGP', 'Sangli'),
(40, 'STR', 'Satara'),
(41, 'MRJ', 'Miraj'),
(42, 'SLI', 'Solapur'),
(43, 'DD', 'Daund'),
(44, 'KWD', 'Kurduwadi'),
(45, 'BARC', 'Baramati'),
(46, 'AK', 'Akola'),
(47, 'NGP', 'Nagpur'),
(48, 'ET', 'Itarsi'),
(49, 'BPL', 'Bhopal'),
(50, 'JBP', 'Jabalpur'),
(51, 'REWA', 'Rewa'),
(52, 'SATNA', 'Satna'),
(53, 'MAU', 'Mau'),
(54, 'BSB', 'Varanasi'),
(55, 'DDU', 'Pt. Deen Dayal Upadhyaya'),
(56, 'ALD', 'Prayagraj'),
(57, 'GKP', 'Gorakhpur'),
(58, 'DBG', 'Darbhanga'),
(59, 'RNC', 'Ranchi'),
(60, 'TATA', 'Tatanagar'),
(61, 'BOK', 'Bokaro Steel City'),
(62, 'DHN', 'Dhanbad'),
(63, 'ASN', 'Asansol'),
(64, 'HWH', 'Howrah'),
(65, 'SDAH', 'Sealdah'),
(66, 'MLDT', 'Malda Town'),
(67, 'NJP', 'New Jalpaiguri'),
(68, 'SGUJ', 'Siliguri'),
(69, 'GHY', 'Guwahati'),
(70, 'DBRG', 'Dibrugarh'),
(71, 'AGTL', 'Agartala'),
(72, 'SCL', 'Silchar'),
(73, 'IMPH', 'Imphal'),
(74, 'MAS', 'Chennai Central'),
(75, 'TBM', 'Tambaram'),
(76, 'PER', 'Perambur'),
(77, 'CBE', 'Coimbatore'),
(78, 'MDU', 'Madurai'),
(79, 'TPJ', 'Tiruchchirappalli'),
(80, 'SA', 'Salem'),
(81, 'ED', 'Erode'),
(82, 'NCJ', 'Nagercoil'),
(83, 'TVC', 'Thiruvananthapuram'),
(84, 'QLN', 'Kollam'),
(85, 'ERS', 'Ernakulam'),
(86, 'MAQ', 'Mangalore'),
(87, 'UBL', 'Hubli'),
(88, 'SBC', 'KSR Bengaluru'),
(89, 'YPR', 'Yesvantpur'),
(90, 'MYS', 'Mysuru'),
(91, 'SC', 'Secunderabad'),
(92, 'HYB', 'Hyderabad'),
(93, 'KZJ', 'Kazipet'),
(94, 'BZA', 'Vijayawada'),
(95, 'GNT', 'Guntur'),
(96, 'RJY', 'Rajahmundry'),
(97, 'VSKP', 'Visakhapatnam'),
(98, 'BBS', 'Bhubaneswar'),
(99, 'CTC', 'Cuttack'),
(100, 'PURI', 'Puri'),
(101, 'RIG', 'Raigarh'),
(102, 'BSP', 'Bilaspur'),
(103, 'DURG', 'Durg'),
(104, 'R', 'Raipur'),
(105, 'JSG', 'Jharsuguda'),
(106, 'SAMB', 'Sambalpur'),
(107, 'KUR', 'Khurda Road'),
(108, 'BAM', 'Berhampur'),
(109, 'VZM', 'Vizianagaram'),
(110, 'TUNI', 'Tuni'),
(111, 'ELR', 'Eluru'),
(112, 'NLR', 'Nellore'),
(113, 'KPD', 'Katpadi'),
(114, 'TEN', 'Tenkasi'),
(115, 'JU', 'Jodhpur'),
(116, 'JP', 'Jaipur'),
(117, 'AII', 'Ajmer'),
(118, 'BKN', 'Bikaner'),
(119, 'RE', 'Rewari'),
(120, 'ROK', 'Rohtak'),
(121, 'KQW', 'Kishanganj'),
(122, 'GAYA', 'Gaya'),
(123, 'MGS', 'Mughalsarai'),
(124, 'KGP', 'Kharagpur'),
(125, 'KIR', 'Katihar'),
(126, 'RMM', 'Rameswaram'),
(127, 'DMM', 'Dharmavaram'),
(128, 'KCG', 'Kacheguda'),
(129, 'BGM', 'Belgaum'),
(130, 'BAY', 'Baiyyappanahalli'),
(131, 'HSRA', 'Hosur'),
(132, 'KJM', 'Krishnarajapuram'),
(133, 'BAND', 'Bandel'),
(134, 'BWN', 'Barddhaman'),
(135, 'RPH', 'Rampurhat'),
(136, 'BGP', 'Bhagalpur'),
(137, 'SIT', 'Sitamarhi'),
(138, 'MFP', 'Muzaffarpur'),
(139, 'NTSK', 'New Tinsukia'),
(140, 'LMG', 'Lumding'),
(141, 'TSK', 'Tinsukia'),
(142, 'DPU', 'Dibrugarh Town'),
(143, 'RNY', 'Rangiya'),
(144, 'NBQ', 'New Bongaigaon'),
(145, 'BHRB', 'Barharwa'),
(146, 'SNT', 'Shantipur'),
(147, 'BJU', 'Barauni'),
(148, 'SEE', 'Sonpur'),
(149, 'MKA', 'Mokama'),
(150, 'KIUL', 'Kiul'),
(151, 'JAJ', 'Jhajha'),
(152, 'JSME', 'Jamalpur'),
(153, 'BXR', 'Buxar'),
(154, 'ARA', 'Arrah'),
(155, 'ND', 'Nagda'),
(156, 'RTM', 'Ratlam');

-- --------------------------------------------------------

--
-- Table structure for table `terms_conditions`
--

CREATE TABLE `terms_conditions` (
  `id` int(11) NOT NULL,
  `version` decimal(5,2) NOT NULL,
  `content` text NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `terms_conditions`
--

INSERT INTO `terms_conditions` (`id`, `version`, `content`, `updated_at`) VALUES
(1, 1.00, '1. Booking Limits: Users are limited to 10 bookings per month. Agents are limited to 50 bookings per month.\n2. Fare Rules: All fares are subject to change based on Quota selected (e.g., Tatkal surcharge, Senior Citizen discount, PWD discount).\n3. Cancellation Policy:\n	- 70% Refund if cancellation is Before 24 Hours of train start time.\n	- 50% Refund if cancellation is Before 4 Hours of train start time.\n	- No refund otherwise.\n	- If Assured Flex is purchased, full payment is refunded.\n4. Data Privacy: Your personal details are stored securely. OTP is for verification purposes only.', '2025-11-05 00:46:00');

-- --------------------------------------------------------

--
-- Table structure for table `trains`
--

CREATE TABLE `trains` (
  `train_id` int(11) NOT NULL,
  `train_no` varchar(20) NOT NULL,
  `train_name` varchar(255) NOT NULL,
  `source_station_id` int(11) NOT NULL,
  `destination_station_id` int(11) NOT NULL,
  `duration` varchar(50) NOT NULL,
  `total_km` int(11) NOT NULL,
  `train_type_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `trains`
--

INSERT INTO `trains` (`train_id`, `train_no`, `train_name`, `source_station_id`, `destination_station_id`, `duration`, `total_km`, `train_type_id`) VALUES
(2, '12952', 'MMCT Tejas Raj Exp.', 1, 30, '15h 40 min', 1384, 1),
(3, '12951', 'NDLS Tejas Raj Exp.', 30, 1, '15h 32m', 1384, 1);

-- --------------------------------------------------------

--
-- Table structure for table `train_coaches`
--

CREATE TABLE `train_coaches` (
  `id` int(11) NOT NULL,
  `train_id` int(11) NOT NULL,
  `coach_type_id` int(11) NOT NULL,
  `num_coaches` int(11) NOT NULL DEFAULT 1 COMMENT 'Number of coaches of this type on the train'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `train_coaches`
--

INSERT INTO `train_coaches` (`id`, `train_id`, `coach_type_id`, `num_coaches`) VALUES
(12, 2, 5, 2),
(13, 2, 4, 5),
(14, 2, 3, 11),
(15, 3, 5, 2),
(16, 3, 4, 5),
(17, 3, 3, 11);

-- --------------------------------------------------------

--
-- Table structure for table `train_quotas`
--

CREATE TABLE `train_quotas` (
  `train_id` int(11) NOT NULL,
  `quota_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `train_quotas`
--

INSERT INTO `train_quotas` (`train_id`, `quota_id`) VALUES
(2, 1),
(2, 2),
(2, 6),
(2, 7),
(3, 1),
(3, 2),
(3, 6),
(3, 7);

-- --------------------------------------------------------

--
-- Table structure for table `train_runs`
--

CREATE TABLE `train_runs` (
  `id` int(11) NOT NULL,
  `train_id` int(11) NOT NULL,
  `day` varchar(10) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `train_runs`
--

INSERT INTO `train_runs` (`id`, `train_id`, `day`) VALUES
(14, 2, 'Mon'),
(15, 2, 'Tue'),
(16, 2, 'Wed'),
(17, 2, 'Thu'),
(18, 2, 'Fri'),
(19, 2, 'Sat'),
(20, 2, 'Sun'),
(21, 3, 'Mon'),
(22, 3, 'Tue'),
(23, 3, 'Wed'),
(24, 3, 'Thu'),
(25, 3, 'Fri'),
(26, 3, 'Sat'),
(27, 3, 'Sun');

-- --------------------------------------------------------

--
-- Table structure for table `train_stops`
--

CREATE TABLE `train_stops` (
  `stop_id` int(11) NOT NULL,
  `train_id` int(11) NOT NULL,
  `stop_name` varchar(255) NOT NULL,
  `stop_order` int(11) NOT NULL,
  `arrival_time` time DEFAULT NULL,
  `departure_time` time DEFAULT NULL,
  `distance_km` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `train_stops`
--

INSERT INTO `train_stops` (`stop_id`, `train_id`, `stop_name`, `stop_order`, `arrival_time`, `departure_time`, `distance_km`) VALUES
(18, 2, 'New Delhi', 1, '16:30:00', '16:55:00', 0),
(19, 2, 'Kota Junction', 2, '21:30:00', '21:40:00', 465),
(20, 2, 'Nagda', 3, '23:57:00', '23:59:00', 690),
(21, 2, 'Ratlam', 4, '00:30:00', '00:33:00', 731),
(22, 2, 'Vadodara', 5, '03:40:00', '03:40:00', 993),
(23, 2, 'Surat', 6, '05:13:00', '05:18:00', 1122),
(24, 2, 'Borivali', 7, '07:40:00', '07:42:00', 1355),
(25, 2, 'Mumbai Central', 8, '08:35:00', '08:45:00', 1384),
(26, 3, 'Mumbai Central', 1, '16:30:00', '17:00:00', 0),
(27, 3, 'Borivali', 2, '17:22:00', '17:24:00', 30),
(28, 3, 'Surat', 3, '19:43:00', '19:48:00', 263),
(29, 3, 'Vadodara', 4, '21:06:00', '21:16:00', 392),
(30, 3, 'Ratlam', 5, '00:25:00', '00:28:00', 653),
(31, 3, 'Nagda', 6, '01:08:00', '01:10:00', 695),
(32, 3, 'Kota Junction', 7, '03:15:00', '03:20:00', 920),
(33, 3, 'New Delhi', 8, '08:32:00', '08:42:00', 1384);

-- --------------------------------------------------------

--
-- Table structure for table `train_types`
--

CREATE TABLE `train_types` (
  `type_id` int(11) NOT NULL,
  `type_name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `is_superfast` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `train_types`
--

INSERT INTO `train_types` (`type_id`, `type_name`, `description`, `is_superfast`) VALUES
(1, 'Premium/High-Speed', 'Rajdhani, Shatabdi, Vande Bharat, Gatimaan, Tejas, Duronto.', 1),
(2, 'Superfast Express', 'Faster than regular express, avg speed over 55 km/hr. Jan Shatabdi, Sampark Kranti, Garib Rath.', 1),
(3, 'Mail/Passenger', 'Most common types, including slower passenger trains and mail trains.', 0),
(4, 'Luxury', 'Premium travel experience with private cabins, high-end amenities.', 0);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `full_name` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `contact_no` varchar(15) NOT NULL,
  `gender` enum('Male','Female','Others') NOT NULL,
  `dob` date NOT NULL,
  `address` text DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `pincode` varchar(10) DEFAULT NULL,
  `state` varchar(100) DEFAULT NULL,
  `user_type` enum('User','Agent') NOT NULL,
  `is_verified` tinyint(1) DEFAULT 0,
  `bookings_this_month` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reset_token` varchar(64) DEFAULT NULL,
  `reset_expiry` bigint(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `username`, `full_name`, `password`, `email`, `contact_no`, `gender`, `dob`, `address`, `city`, `pincode`, `state`, `user_type`, `is_verified`, `bookings_this_month`, `created_at`, `reset_token`, `reset_expiry`) VALUES
(1, 'faiz456', 'Faiz Ansari', '$2y$10$waBPadXtV7Dd3mLtWZPTEuMkGckFgGWg7izIRj/TwRp467qsBCHKK', '23bmiit010@gmail.com', '9558404024', 'Male', '2003-05-01', '506, Anjali Chembers, Near Old Bus Stop', 'Vyara', '394650', 'Gujarat', 'User', 1, 0, '2025-11-06 16:06:42', NULL, NULL),
(2, 'alfii123', 'Alfisha Ansari', '$2y$10$fOT3XfZyaxm7exKC5Ua7SerD2L9T88b8aGc41HAVQQ8zHNF5.SYk6', '24amtics0004@gmail.com', '7990120715', 'Female', '2006-04-28', '506, Anjali Chembers, Near Old Bus Stop', 'Vyara', '394650', 'Gujarat', 'User', 1, 0, '2025-11-07 05:15:18', NULL, NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`admin_id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `bookings`
--
ALTER TABLE `bookings`
  ADD PRIMARY KEY (`booking_id`),
  ADD UNIQUE KEY `pnr_number` (`pnr_number`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `train_id` (`train_id`),
  ADD KEY `fk_booking_quota` (`quota_booked_id`);

--
-- Indexes for table `cancellation_history`
--
ALTER TABLE `cancellation_history`
  ADD PRIMARY KEY (`cancel_id`),
  ADD KEY `booking_id` (`booking_id`);

--
-- Indexes for table `coach_types`
--
ALTER TABLE `coach_types`
  ADD PRIMARY KEY (`coach_type_id`),
  ADD UNIQUE KEY `coach_code_prefix` (`coach_code_prefix`),
  ADD KEY `fk_coach_class_code` (`class_code`);

--
-- Indexes for table `fare_rules`
--
ALTER TABLE `fare_rules`
  ADD PRIMARY KEY (`class_id`),
  ADD UNIQUE KEY `class_code` (`class_code`);

--
-- Indexes for table `passengers`
--
ALTER TABLE `passengers`
  ADD PRIMARY KEY (`passenger_id`),
  ADD KEY `booking_id` (`booking_id`),
  ADD KEY `quota_used_id` (`quota_used_id`);

--
-- Indexes for table `quota_fares`
--
ALTER TABLE `quota_fares`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `quota_name` (`quota_name`);

--
-- Indexes for table `stations`
--
ALTER TABLE `stations`
  ADD PRIMARY KEY (`station_id`),
  ADD UNIQUE KEY `station_code` (`station_code`);

--
-- Indexes for table `terms_conditions`
--
ALTER TABLE `terms_conditions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `version` (`version`);

--
-- Indexes for table `trains`
--
ALTER TABLE `trains`
  ADD PRIMARY KEY (`train_id`),
  ADD UNIQUE KEY `train_no` (`train_no`),
  ADD KEY `source_station_id` (`source_station_id`),
  ADD KEY `destination_station_id` (`destination_station_id`),
  ADD KEY `fk_train_type` (`train_type_id`);

--
-- Indexes for table `train_coaches`
--
ALTER TABLE `train_coaches`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_train_coach` (`train_id`,`coach_type_id`),
  ADD KEY `fk_coach_type_link` (`coach_type_id`);

--
-- Indexes for table `train_quotas`
--
ALTER TABLE `train_quotas`
  ADD PRIMARY KEY (`train_id`,`quota_id`),
  ADD KEY `quota_id` (`quota_id`);

--
-- Indexes for table `train_runs`
--
ALTER TABLE `train_runs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `train_id` (`train_id`);

--
-- Indexes for table `train_stops`
--
ALTER TABLE `train_stops`
  ADD PRIMARY KEY (`stop_id`),
  ADD KEY `train_id` (`train_id`);

--
-- Indexes for table `train_types`
--
ALTER TABLE `train_types`
  ADD PRIMARY KEY (`type_id`),
  ADD UNIQUE KEY `type_name` (`type_name`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `admin_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `bookings`
--
ALTER TABLE `bookings`
  MODIFY `booking_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `cancellation_history`
--
ALTER TABLE `cancellation_history`
  MODIFY `cancel_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `coach_types`
--
ALTER TABLE `coach_types`
  MODIFY `coach_type_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `fare_rules`
--
ALTER TABLE `fare_rules`
  MODIFY `class_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `passengers`
--
ALTER TABLE `passengers`
  MODIFY `passenger_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `quota_fares`
--
ALTER TABLE `quota_fares`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `stations`
--
ALTER TABLE `stations`
  MODIFY `station_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=157;

--
-- AUTO_INCREMENT for table `terms_conditions`
--
ALTER TABLE `terms_conditions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `trains`
--
ALTER TABLE `trains`
  MODIFY `train_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `train_coaches`
--
ALTER TABLE `train_coaches`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `train_runs`
--
ALTER TABLE `train_runs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=28;

--
-- AUTO_INCREMENT for table `train_stops`
--
ALTER TABLE `train_stops`
  MODIFY `stop_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=34;

--
-- AUTO_INCREMENT for table `train_types`
--
ALTER TABLE `train_types`
  MODIFY `type_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `bookings`
--
ALTER TABLE `bookings`
  ADD CONSTRAINT `bookings_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`),
  ADD CONSTRAINT `bookings_ibfk_2` FOREIGN KEY (`train_id`) REFERENCES `trains` (`train_id`),
  ADD CONSTRAINT `fk_booking_quota` FOREIGN KEY (`quota_booked_id`) REFERENCES `quota_fares` (`id`);

--
-- Constraints for table `cancellation_history`
--
ALTER TABLE `cancellation_history`
  ADD CONSTRAINT `cancellation_history_ibfk_1` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`booking_id`);

--
-- Constraints for table `coach_types`
--
ALTER TABLE `coach_types`
  ADD CONSTRAINT `fk_coach_to_fare` FOREIGN KEY (`class_code`) REFERENCES `fare_rules` (`class_code`) ON UPDATE CASCADE;

--
-- Constraints for table `passengers`
--
ALTER TABLE `passengers`
  ADD CONSTRAINT `passengers_ibfk_1` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`booking_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `passengers_ibfk_2` FOREIGN KEY (`quota_used_id`) REFERENCES `quota_fares` (`id`);

--
-- Constraints for table `trains`
--
ALTER TABLE `trains`
  ADD CONSTRAINT `fk_train_type` FOREIGN KEY (`train_type_id`) REFERENCES `train_types` (`type_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `trains_ibfk_1` FOREIGN KEY (`source_station_id`) REFERENCES `stations` (`station_id`),
  ADD CONSTRAINT `trains_ibfk_2` FOREIGN KEY (`destination_station_id`) REFERENCES `stations` (`station_id`);

--
-- Constraints for table `train_coaches`
--
ALTER TABLE `train_coaches`
  ADD CONSTRAINT `fk_coach_type_link` FOREIGN KEY (`coach_type_id`) REFERENCES `coach_types` (`coach_type_id`),
  ADD CONSTRAINT `fk_train_coach_link` FOREIGN KEY (`train_id`) REFERENCES `trains` (`train_id`) ON DELETE CASCADE;

--
-- Constraints for table `train_quotas`
--
ALTER TABLE `train_quotas`
  ADD CONSTRAINT `train_quotas_ibfk_1` FOREIGN KEY (`train_id`) REFERENCES `trains` (`train_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `train_quotas_ibfk_2` FOREIGN KEY (`quota_id`) REFERENCES `quota_fares` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `train_runs`
--
ALTER TABLE `train_runs`
  ADD CONSTRAINT `train_runs_ibfk_1` FOREIGN KEY (`train_id`) REFERENCES `trains` (`train_id`) ON DELETE CASCADE;

--
-- Constraints for table `train_stops`
--
ALTER TABLE `train_stops`
  ADD CONSTRAINT `train_stops_ibfk_1` FOREIGN KEY (`train_id`) REFERENCES `trains` (`train_id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
