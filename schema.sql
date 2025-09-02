CREATE DATABASE library_db;
USE library_db;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    fullName VARCHAR(255) NOT NULL,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    userType ENUM('student', 'staff', 'librarian') NOT NULL,
    role VARCHAR(50),
    level VARCHAR(50),
    approved BOOLEAN DEFAULT FALSE,
    profilePicture VARCHAR(255)
);

CREATE TABLE books (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    author VARCHAR(255) NOT NULL,
    isbn VARCHAR(13) UNIQUE NOT NULL,
    publication_year INT,
    category VARCHAR(100),
    available BOOLEAN DEFAULT TRUE,
    borrowerId INT,
    FOREIGN KEY (borrowerId) REFERENCES users(id)
);

CREATE TABLE borrowings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    userId INT,
    bookId INT,
    borrowDate DATETIME NOT NULL,
    dueDate DATETIME NOT NULL,
    returnDate DATETIME,
    FOREIGN KEY (userId) REFERENCES users(id),
    FOREIGN KEY (bookId) REFERENCES books(id)
);

CREATE TABLE fines (
    id INT AUTO_INCREMENT PRIMARY KEY,
    userId INT,
    borrowingId INT,
    amount DECIMAL(10, 2) NOT NULL,
    paid BOOLEAN DEFAULT FALSE,
    FOREIGN KEY (userId) REFERENCES users(id),
    FOREIGN KEY (borrowingId) REFERENCES borrowings(id)
);

CREATE TABLE notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    userId INT,
    message TEXT NOT NULL,
    createdAt DATETIME NOT NULL,
    FOREIGN KEY (userId) REFERENCES users(id)
);