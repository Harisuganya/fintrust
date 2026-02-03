-- FinTrust Loan Prediction Portal - MySQL Database Schema
-- Created: 2025-10-10

-- Create database
CREATE DATABASE IF NOT EXISTS fintrust_db;
USE fintrust_db;

-- Users table for storing registered users
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Feedback table for storing user feedback
CREATE TABLE IF NOT EXISTS feedback (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Loan applications table for storing loan prediction requests
CREATE TABLE IF NOT EXISTS loan_applications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_email VARCHAR(100),
    applicant_name VARCHAR(100) NOT NULL,
    gender ENUM('Male', 'Female', 'Other') NOT NULL,
    married ENUM('Yes', 'No') NOT NULL,
    dependents INT NOT NULL,
    education ENUM('Graduate', 'Not Graduate') NOT NULL,
    self_employed ENUM('Yes', 'No') NOT NULL,
    applicant_income DECIMAL(10, 2) NOT NULL,
    coapplicant_income DECIMAL(10, 2) DEFAULT 0,
    loan_amount DECIMAL(10, 2) NOT NULL,
    loan_amount_term INT NOT NULL,
    credit_history ENUM('Good', 'Bad') NOT NULL,
    property_area ENUM('Urban', 'Semiurban', 'Rural') NOT NULL,
    prediction_result VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_email) REFERENCES users(email) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insert default admin user (password: admin123)
-- Note: In production, use password_hash() for security
INSERT INTO users (name, email, password) VALUES 
('Admin', 'admin@fintrust.in', 'admin123')
ON DUPLICATE KEY UPDATE name='Admin';

-- Sample data for testing (optional)
INSERT INTO feedback (name, message) VALUES 
('John Doe', 'Great service! Very helpful in understanding loan eligibility.'),
('Jane Smith', 'The prediction system is accurate and easy to use.')
ON DUPLICATE KEY UPDATE name=name;
