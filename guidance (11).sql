-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 07, 2025 at 05:07 AM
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
-- Database: `guidance`
--

-- --------------------------------------------------------

--
-- Table structure for table `account`
--

CREATE TABLE `account` (
  `AccountID` int(11) NOT NULL,
  `UserName` text NOT NULL,
  `Password` text NOT NULL,
  `Role` enum('Student','Staff','Admin') NOT NULL,
  `IsActive` tinyint(1) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `account`
--

INSERT INTO `account` (`AccountID`, `UserName`, `Password`, `Role`, `IsActive`) VALUES
(1, 'carlowedeala2020@gmail.com', '$2y$10$kny4gkulL4ude.o4oX6MVuKdfLvJW.Vr6kEgpxVtLh75qS1OdqQSi', 'Student', 1),
(12, 'jerald', '$2y$10$1oDN9yX9SEXgKx4AJ48jE.2CUnXmbP7vnUFF2vcl.Es.aeeN2Iitu', 'Student', 1),
(14, 'admin', '$2y$10$UdvvQw.2rjdp3lxXNtxUR.X5OrEVO8Z/KfwWrbVcU9ARbY84yV946', 'Admin', 1),
(17, 'asutillajohn455@gmail.com', '$2y$10$whRnHcyr45dxKi2zMbKBN.AiejhJKks0KN59FwMYdUNiR0v3RJxuG', 'Student', 1),
(19, 'staff', '$2y$10$EGBtNdU1Y0GEcJfnouReuOjNNpqM4ohT0IgCA2ICi6P3cCMBYKGzS', 'Staff', 1),
(20, 'asd@gmail.com', '$2y$10$FMh7p/tT319CkwdhmruBN.LWnU7T6Ve7MbCjF6nXwfFeckauq6HqW', 'Student', 1),
(21, 'Warnel', '$2y$10$qEYb3EPxBcDCYtCQsXVaCetLMfVQzOZR9DZaLl/OiTZFIbmh6Pzz.', 'Staff', 1);

-- --------------------------------------------------------

--
-- Table structure for table `additionalinformation`
--

CREATE TABLE `additionalinformation` (
  `AID` int(11) NOT NULL,
  `LivingArrangement` text NOT NULL,
  `SourceofFinancial` text NOT NULL,
  `Transportation` text NOT NULL,
  `EmergencyName` text NOT NULL,
  `EmergencyAddress` text NOT NULL,
  `EmergencyNumber` text NOT NULL,
  `StudentID` int(11) NOT NULL,
  `ProfilePicture` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `additionalinformation`
--

INSERT INTO `additionalinformation` (`AID`, `LivingArrangement`, `SourceofFinancial`, `Transportation`, `EmergencyName`, `EmergencyAddress`, `EmergencyNumber`, `StudentID`, `ProfilePicture`) VALUES
(1, 'home', 'family', 'commute', 'Casina Deala', 'address', '09124354678', 4, 'Uploads/profile_4_1762480647.png'),
(2, 'home', 'family', 'commute', 'Casina Deala', 'None', '09124354678', 5, 'uploads/profile_5_1760336784.png');

-- --------------------------------------------------------

--
-- Table structure for table `form`
--

CREATE TABLE `form` (
  `FormID` int(11) NOT NULL,
  `StudentID` int(11) NOT NULL,
  `MarriageID` int(11) NOT NULL,
  `AID` int(11) NOT NULL,
  `Approvedate` date NOT NULL,
  `ApproveStat` tinyint(1) NOT NULL DEFAULT 0,
  `CivilStatus` enum('Single','Married','Widowed') NOT NULL,
  `Contactnum` text NOT NULL,
  `Email` text NOT NULL,
  `Address` text NOT NULL,
  `Nationality` text NOT NULL,
  `Religion` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `form`
--

INSERT INTO `form` (`FormID`, `StudentID`, `MarriageID`, `AID`, `Approvedate`, `ApproveStat`, `CivilStatus`, `Contactnum`, `Email`, `Address`, `Nationality`, `Religion`) VALUES
(1, 5, 9, 2, '2025-10-17', 1, 'Single', '09663995499', 'asutillajohn455@gmail.com', 'None', 'filipino', 'christian'),
(2, 4, 19, 1, '0000-00-00', 0, 'Single', '09663995499', 'carlowedeala2020@gmail.com', 'None', 'filipino', 'christian');

-- --------------------------------------------------------

--
-- Table structure for table `guidancerecord`
--

CREATE TABLE `guidancerecord` (
  `GRID` int(11) NOT NULL,
  `StudentID` int(11) NOT NULL,
  `AccountID` int(11) NOT NULL,
  `Purpose` text NOT NULL,
  `Remarks` text DEFAULT NULL,
  `Date` date NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `guidancerecord`
--

INSERT INTO `guidancerecord` (`GRID`, `StudentID`, `AccountID`, `Purpose`, `Remarks`, `Date`) VALUES
(2, 5, 19, 'as', 'as', '2025-10-01'),
(3, 4, 19, 'dsa', 'sad', '2025-10-17');

-- --------------------------------------------------------

--
-- Table structure for table `marriageinformation`
--

CREATE TABLE `marriageinformation` (
  `MarriageID` int(11) NOT NULL,
  `StudentID` int(11) NOT NULL,
  `FirstName` text NOT NULL,
  `MiddleName` text NOT NULL,
  `LastName` text NOT NULL,
  `DateOfBirth` date NOT NULL,
  `Nationality` text NOT NULL,
  `NumberOfChildren` int(11) NOT NULL,
  `DateOfMarriage` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `marriageinformation`
--

INSERT INTO `marriageinformation` (`MarriageID`, `StudentID`, `FirstName`, `MiddleName`, `LastName`, `DateOfBirth`, `Nationality`, `NumberOfChildren`, `DateOfMarriage`) VALUES
(9, 5, 'N/A', 'N/A', 'N/A', '0000-00-00', 'N/A', 0, '0000-00-00'),
(17, 4, 'N/A', 'N/A', 'N/A', '0000-00-00', 'N/A', 0, '0000-00-00'),
(18, 4, 'N/A', 'N/A', 'N/A', '0000-00-00', 'N/A', 0, '0000-00-00'),
(19, 4, 'N/A', 'N/A', 'N/A', '0000-00-00', 'N/A', 0, '0000-00-00');

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `SettingID` int(11) NOT NULL,
  `FormSubmissionStatus` enum('open','closed') DEFAULT 'open',
  `LastUpdated` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `student`
--

CREATE TABLE `student` (
  `StudentID` int(11) NOT NULL,
  `AccountID` int(11) NOT NULL,
  `FirstName` text NOT NULL,
  `MiddleName` text NOT NULL,
  `LastName` text NOT NULL,
  `YearLevel` text NOT NULL,
  `Course` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `student`
--

INSERT INTO `student` (`StudentID`, `AccountID`, `FirstName`, `MiddleName`, `LastName`, `YearLevel`, `Course`) VALUES
(4, 1, 'Carlowe', 'Delusa', 'Deala', '3', 'BSIT'),
(5, 12, 'Jerald Jhun', 'J', 'Dela Pena', '3', 'BSHM'),
(6, 17, 'Marnel', 'a', 'Asutilla', '1', 'BSIT'),
(7, 20, 'as', 'f', 'asd', '2', 'BSIT');

-- --------------------------------------------------------

--
-- Table structure for table `testingrecord`
--

CREATE TABLE `testingrecord` (
  `TRID` int(11) NOT NULL,
  `StudentID` int(11) NOT NULL,
  `TestName` text NOT NULL,
  `Purpose` text NOT NULL,
  `Result` text NOT NULL,
  `DateTaken` date NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `testingrecord`
--

INSERT INTO `testingrecord` (`TRID`, `StudentID`, `TestName`, `Purpose`, `Result`, `DateTaken`) VALUES
(2, 5, 'IQ TEST', 'EXAM', 'he dum', '2025-10-17');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `account`
--
ALTER TABLE `account`
  ADD PRIMARY KEY (`AccountID`);

--
-- Indexes for table `additionalinformation`
--
ALTER TABLE `additionalinformation`
  ADD PRIMARY KEY (`AID`),
  ADD KEY `StudentID` (`StudentID`);

--
-- Indexes for table `form`
--
ALTER TABLE `form`
  ADD PRIMARY KEY (`FormID`),
  ADD KEY `StudentID` (`StudentID`),
  ADD KEY `Marriageinformation` (`MarriageID`),
  ADD KEY `additionalinformation` (`AID`),
  ADD KEY `FormID` (`FormID`);

--
-- Indexes for table `guidancerecord`
--
ALTER TABLE `guidancerecord`
  ADD PRIMARY KEY (`GRID`),
  ADD KEY `AccountID` (`AccountID`),
  ADD KEY `StudentID` (`StudentID`);

--
-- Indexes for table `marriageinformation`
--
ALTER TABLE `marriageinformation`
  ADD PRIMARY KEY (`MarriageID`),
  ADD KEY `StudentID` (`StudentID`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`SettingID`);

--
-- Indexes for table `student`
--
ALTER TABLE `student`
  ADD PRIMARY KEY (`StudentID`),
  ADD KEY `AccountID` (`AccountID`);

--
-- Indexes for table `testingrecord`
--
ALTER TABLE `testingrecord`
  ADD PRIMARY KEY (`TRID`),
  ADD KEY `StudentID` (`StudentID`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `account`
--
ALTER TABLE `account`
  MODIFY `AccountID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- AUTO_INCREMENT for table `additionalinformation`
--
ALTER TABLE `additionalinformation`
  MODIFY `AID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `form`
--
ALTER TABLE `form`
  MODIFY `FormID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `guidancerecord`
--
ALTER TABLE `guidancerecord`
  MODIFY `GRID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `marriageinformation`
--
ALTER TABLE `marriageinformation`
  MODIFY `MarriageID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT for table `settings`
--
ALTER TABLE `settings`
  MODIFY `SettingID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=24;

--
-- AUTO_INCREMENT for table `student`
--
ALTER TABLE `student`
  MODIFY `StudentID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `testingrecord`
--
ALTER TABLE `testingrecord`
  MODIFY `TRID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `additionalinformation`
--
ALTER TABLE `additionalinformation`
  ADD CONSTRAINT `additionalinformation_ibfk_1` FOREIGN KEY (`StudentID`) REFERENCES `student` (`StudentID`);

--
-- Constraints for table `form`
--
ALTER TABLE `form`
  ADD CONSTRAINT `form_ibfk_1` FOREIGN KEY (`StudentID`) REFERENCES `student` (`StudentID`),
  ADD CONSTRAINT `form_ibfk_2` FOREIGN KEY (`MarriageID`) REFERENCES `marriageinformation` (`MarriageID`),
  ADD CONSTRAINT `form_ibfk_3` FOREIGN KEY (`AID`) REFERENCES `additionalinformation` (`AID`);

--
-- Constraints for table `guidancerecord`
--
ALTER TABLE `guidancerecord`
  ADD CONSTRAINT `guidancerecord_ibfk_1` FOREIGN KEY (`AccountID`) REFERENCES `account` (`AccountID`),
  ADD CONSTRAINT `guidancerecord_ibfk_2` FOREIGN KEY (`StudentID`) REFERENCES `student` (`StudentID`);

--
-- Constraints for table `marriageinformation`
--
ALTER TABLE `marriageinformation`
  ADD CONSTRAINT `marriageinformation_ibfk_1` FOREIGN KEY (`StudentID`) REFERENCES `student` (`StudentID`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `student`
--
ALTER TABLE `student`
  ADD CONSTRAINT `student_ibfk_1` FOREIGN KEY (`AccountID`) REFERENCES `account` (`AccountID`);

--
-- Constraints for table `testingrecord`
--
ALTER TABLE `testingrecord`
  ADD CONSTRAINT `testingrecord_ibfk_1` FOREIGN KEY (`StudentID`) REFERENCES `student` (`StudentID`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
