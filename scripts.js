document.addEventListener('DOMContentLoaded', () => {
    // User type toggle for registration
    const userTypeSelect = document.getElementById('userType');
    const studentFields = document.getElementById('studentFields');
    const staffFields = document.getElementById('staffFields');
    if (userTypeSelect && studentFields && staffFields) {
        userTypeSelect.addEventListener('change', () => {
            studentFields.style.display = userTypeSelect.value === 'student' ? 'block' : 'none';
            staffFields.style.display = userTypeSelect.value === 'staff' ? 'block' : 'none';
        });
    }
    // Load profile data and set dashboard links
    const profilePicture = document.getElementById('userProfilePicture');
    const currentProfilePicture = document.getElementById('currentProfilePicture');
    const userFullName = document.getElementById('userFullName');
    const userUsername = document.getElementById('userUsername');
    const userEmail = document.getElementById('userEmail');
    const userRole = document.getElementById('userRole');
    const userLevel = document.getElementById('userLevel');
    const userLevelContainer = document.getElementById('userLevelContainer');
    if (profilePicture || userFullName || currentProfilePicture) {
        fetch('api.php?action=getProfile')
            .then(response => {
                if (!response.ok) throw new Error(`Failed to fetch profile: ${response.status}`);
                return response.json();
            })
            .then(data => {
                if (data.error) {
                    console.error('Profile error:', data.error);
                    return;
                }
                if (userFullName) userFullName.textContent = data.fullName || '';
                if (userUsername) userUsername.textContent = data.username || '';
                if (userEmail) userEmail.textContent = data.email || '';
                if (userRole) userRole.textContent = data.role || data.userType;
                if (userLevel && data.level) {
                    userLevel.textContent = data.level || '';
                    if (userLevelContainer) userLevelContainer.style.display = data.level ? 'block' : 'none';
                }
                if (profilePicture && data.profilePicture) {
                    profilePicture.src = data.profilePicture;
                    profilePicture.style.display = 'block';
                }
                if (currentProfilePicture && data.profilePicture) {
                    currentProfilePicture.src = data.profilePicture;
                    currentProfilePicture.style.display = 'block';
                }
                // Set dashboard link based on userType
                const dashboardLink = document.getElementById('dashboardLink');
                if (dashboardLink) {
                    const dashboardUrl = data.userType === 'librarian' ? 'dashboard.html' :
                                        data.userType === 'staff' ? 'staff-dashboard.html' :
                                        data.userType === 'student' ? 'student-dashboard.html' : 'login.html';
                    dashboardLink.setAttribute('href', dashboardUrl);
                    console.log(`Dashboard link set to: ${dashboardUrl} for userType: ${data.userType}`);
                }
                // Show management nav for librarians
                const managementNav = document.getElementById('managementNav');
                if (managementNav && data.userType === 'librarian') {
                    managementNav.style.display = 'flex';
                }
                // Show librarian management section
                const librarianManagement = document.getElementById('librarianManagement');
                if (librarianManagement && data.userType === 'librarian') {
                    librarianManagement.style.display = 'block';
                }
            })
            .catch(error => {
                console.error('Error fetching profile:', error);
                const dashboardLink = document.getElementById('dashboardLink');
                if (dashboardLink) {
                    dashboardLink.setAttribute('href', 'login.html');
                    console.log('Profile fetch failed, dashboard link set to login.html');
                }
                alert('Error fetching profile: ' + error.message);
            });
    }
    // Load books by department
    const departmentBooks = document.getElementById('departmentBooks');
    const loadBooks = () => {
        if (departmentBooks) {
            fetch('api.php?action=getBooksByDepartment')
                .then(response => response.json())
                .then(data => {
                    departmentBooks.innerHTML = '';
                    for (const [dept, books] of Object.entries(data)) {
                        const deptSection = document.createElement('div');
                        deptSection.className = 'department-section';
                        deptSection.innerHTML = `
                            <h3 class="dept-toggle">${dept} <span class="toggle-icon">▼</span></h3>
                            <div class="dept-books" style="display: none;">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Title</th>
                                            <th>Author</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        ${books.map(book => `
                                            <tr>
                                                <td>${book.title}</td>
                                                <td>${book.author}</td>
                                                <td>
                                                    ${book.available ? `
                                                        <button class="btn borrow-btn" data-book-id="${book.id}">Borrow</button>
                                                    ` : 'Not Available'}
                                                </td>
                                            </tr>
                                        `).join('')}
                                    </tbody>
                                </table>
                            </div>
                        `;
                        departmentBooks.appendChild(deptSection);
                    }
                    document.querySelectorAll('.dept-toggle').forEach(toggle => {
                        toggle.addEventListener('click', () => {
                            const booksDiv = toggle.nextElementSibling;
                            const icon = toggle.querySelector('.toggle-icon');
                            booksDiv.style.display = booksDiv.style.display === 'none' ? 'block' : 'none';
                            icon.textContent = booksDiv.style.display === 'none' ? '▼' : '▲';
                        });
                    });
                    document.querySelectorAll('.borrow-btn').forEach(btn => {
                        btn.addEventListener('click', () => {
                            fetch('api.php?action=borrowBook', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify({ bookId: btn.dataset.bookId })
                            })
                                .then(response => response.json())
                                .then(data => {
                                    alert(data.success ? data.message : data.error);
                                    if (data.success) {
                                        loadBooks();
                                        // Refresh borrowings tables
                                        if (document.getElementById('borrowingsTable')) loadBorrowingsTable();
                                        if (document.getElementById('myBorrowingsTable')) loadMyBorrowingsTable();
                                    }
                                });
                        });
                    });
                });
        }
    };
    loadBooks();
    // Load all borrowings (librarian)
    const borrowingsTable = document.getElementById('borrowingsTable');
    function loadBorrowingsTable() {
        if (borrowingsTable) {
            fetch('api.php?action=checkOverdue')
                .then(() => fetch('api.php?action=getBorrowings'))
                .then(response => response.json())
                .then(data => {
                    borrowingsTable.innerHTML = data.map(borrowing => `
                        <tr>
                            <td>${borrowing.username}</td>
                            <td>${borrowing.title}</td>
                            <td>${borrowing.borrowDate}</td>
                            <td>${borrowing.dueDate}</td>
                            <td>${borrowing.returnDate ? 'Returned' : `<button class="btn return-btn" data-borrowing-id="${borrowing.id}">Return</button>`}</td>
                            <td>${borrowing.fineId ? (borrowing.paid ? 'Paid' : `<button class="btn pay-fine-btn" data-fine-id="${borrowing.fineId}">Pay $${borrowing.amount}</button>`) : ''}</td>
                        </tr>
                    `).join('');
                    document.querySelectorAll('.return-btn').forEach(btn => {
                        btn.addEventListener('click', () => {
                            fetch('api.php?action=returnBookLibrarian', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify({ borrowingId: btn.dataset.borrowingId })
                            })
                                .then(response => response.json())
                                .then(data => {
                                    alert(data.success ? data.message : data.error);
                                    if (data.success) loadBorrowingsTable();
                                });
                        });
                    });
                    document.querySelectorAll('.pay-fine-btn').forEach(btn => {
                        btn.addEventListener('click', () => {
                            fetch('api.php?action=markFinePaid', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify({ fineId: btn.dataset.fineId })
                            })
                                .then(response => response.json())
                                .then(data => {
                                    alert(data.success ? data.message : data.error);
                                    if (data.success) loadBorrowingsTable();
                                });
                        });
                    });
                });
        }
    }
    if (borrowingsTable) loadBorrowingsTable();
    // Load user's borrowings (student/staff)
    const myBorrowingsTable = document.getElementById('myBorrowingsTable');
    function loadMyBorrowingsTable() {
        if (myBorrowingsTable) {
            fetch('api.php?action=getBorrowings')
                .then(response => response.json())
                .then(data => {
                    myBorrowingsTable.innerHTML = data.map(borrowing => `
                        <tr>
                            <td>${borrowing.title}</td>
                            <td>${borrowing.borrowDate}</td>
                            <td>${borrowing.dueDate}</td>
                            <td>${borrowing.returnDate ? 'Returned' : `<button class="btn return-btn" data-borrowing-id="${borrowing.id}">Return</button>`}</td>
                            <td>${borrowing.fineId ? (borrowing.paid ? 'Paid' : `<button class="btn pay-fine-btn" data-fine-id="${borrowing.fineId}">Pay $${borrowing.amount}</button>`) : ''}</td>
                        </tr>
                    `).join('');
                    document.querySelectorAll('.return-btn').forEach(btn => {
                        btn.addEventListener('click', () => {
                            fetch('api.php?action=returnBook', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify({ borrowingId: btn.dataset.borrowingId })
                            })
                                .then(response => response.json())
                                .then(data => {
                                    alert(data.success ? data.message : data.error);
                                    if (data.success) loadMyBorrowingsTable();
                                });
                        });
                    });
                    document.querySelectorAll('.pay-fine-btn').forEach(btn => {
                        btn.addEventListener('click', () => {
                            fetch('api.php?action=payFine', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify({ fineId: btn.dataset.fineId })
                            })
                                .then(response => response.json())
                                .then(data => {
                                    alert(data.success ? data.message : data.error);
                                    if (data.success) loadMyBorrowingsTable();
                                });
                        });
                    });
                });
        }
    }
    if (myBorrowingsTable) loadMyBorrowingsTable();
    // Load fines (librarian)
    const finesTable = document.getElementById('finesTable');
    if (finesTable) {
        fetch('api.php?action=checkOverdue')
            .then(() => fetch('api.php?action=getAllFines'))
            .then(response => response.json())
            .then(data => {
                if (data.length > 0) {
                    document.getElementById('fines').style.display = 'block';
                    finesTable.innerHTML = data.map(fine => `
                        <tr>
                            <td>${fine.username}</td>
                            <td>${fine.title}</td>
                            <td>${fine.amount}</td>
                            <td>${fine.paid ? 'Paid' : 'Unpaid'}</td>
                            <td>${fine.paid ? '' : `<button class="btn mark-paid-btn" data-fine-id="${fine.id}">Mark as Paid</button>`}</td>
                        </tr>
                    `).join('');
                    document.querySelectorAll('.mark-paid-btn').forEach(btn => {
                        btn.addEventListener('click', () => {
                            fetch('api.php?action=markFinePaid', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify({ fineId: btn.dataset.fineId })
                            })
                                .then(response => response.json())
                                .then(data => {
                                    alert(data.success ? data.message : data.error);
                                    if (data.success) {
                                        window.location.reload();
                                    }
                                });
                        });
                    });
                }
            });
    }
    // Load notifications
    const notificationsList = document.getElementById('notificationsList');
    if (notificationsList) {
        fetch('api.php?action=getNotifications')
            .then(response => response.json())
            .then(data => {
                if (data.length > 0) {
                    document.getElementById('notifications').style.display = 'block';
                    notificationsList.innerHTML = data.map(notification => `
                        <p>${notification.message} - ${notification.createdAt}</p>
                    `).join('');
                }
            });
    }
    // Search form handling
    const searchForm = document.getElementById('searchForm');
    if (searchForm) {
        searchForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const formData = new FormData(searchForm);
            const query = formData.get('query');
            const searchType = formData.get('searchType');
            const response = await fetch(`api.php?action=searchBooks&query=${encodeURIComponent(query)}&searchType=${searchType}`);
            const data = await response.json();
            const searchResultsTable = document.getElementById('searchResultsTable');
            searchResultsTable.innerHTML = data.map(book => `
                <tr>
                    <td>${book.title}</td>
                    <td>${book.author}</td>
                    <td>${book.category}</td>
                    <td>${book.publication_year}</td>
                    <td>
                        ${book.available ? `
                            <button class="btn borrow-btn" data-book-id="${book.id}">Borrow</button>
                        ` : 'Not Available'}
                    </td>
                </tr>
            `).join('');
            document.querySelectorAll('.borrow-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    fetch('api.php?action=borrowBook', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ bookId: btn.dataset.bookId })
                    })
                        .then(response => response.json())
                        .then(data => {
                            alert(data.success ? data.message : data.error);
                            if (data.success) {
                                window.location.reload();
                                if (document.getElementById('borrowingsTable')) loadBorrowingsTable();
                                if (document.getElementById('myBorrowingsTable')) loadMyBorrowingsTable();
                            }
                        });
                });
            });
        });
    }
    // Login form handling
    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
        loginForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const formData = new FormData(loginForm);
            try {
                const response = await fetch('api.php?action=login', {
                    method: 'POST',
                    body: formData
                });
                const result = await response.json();
                if (result.success) {
                    window.location.href = result.dashboardUrl;
                } else {
                    alert(result.error || 'Login failed. Please try again.');
                }
            } catch (error) {
                console.error('Login error:', error);
                alert('Error during login: ' + error.message);
            }
        });
    }
    // Profile form handling
    const profileForm = document.getElementById('profileForm');
    if (profileForm) {
        profileForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const formData = new FormData(profileForm);
            try {
                const response = await fetch('api.php?action=updateProfile', {
                    method: 'POST',
                    body: formData
                });
                const result = await response.json();
                if (result.success) {
                    alert('Profile updated successfully');
                    const userType = (await (await fetch('api.php?action=getProfile')).json()).userType;
                    window.location.href = userType === 'librarian' ? 'dashboard.html' : (userType === 'staff' ? 'staff-dashboard.html' : 'student-dashboard.html');
                } else {
                    alert(result.error || 'Failed to update profile');
                }
            } catch (error) {
                console.error('Profile update error:', error);
                alert('Error updating profile: ' + error.message);
            }
        });
    }
    // Register form handling
    const registerForm = document.getElementById('registerForm');
    if (registerForm) {
        registerForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const formData = new FormData(registerForm);
            try {
                const response = await fetch('api.php?action=register', {
                    method: 'POST',
                    body: formData
                });
                const result = await response.json();
                if (result.success) {
                    alert('Registration successful! Please log in.');
                    window.location.href = 'login.html';
                } else {
                    alert(result.error || 'Registration failed. Please try again.');
                }
            } catch (error) {
                console.error('Registration error:', error);
                alert('Error during registration: ' + error.message);
            }
        });
    }
    // Fines management for librarians
    const librarianFinesTable = document.getElementById('librarianFinesTable');
    if (librarianFinesTable) {
        fetch('api.php?action=getAllFines')
            .then(response => response.json())
            .then(data => {
                librarianFinesTable.innerHTML = data.map(fine => `
                    <tr>
                        <td>${fine.username}</td>
                        <td>${fine.title}</td>
                        <td>${fine.amount}</td>
                        <td>${fine.paid ? 'Paid' : 'Unpaid'}</td>
                        <td>${!fine.paid ? `<button class="btn mark-paid-btn" data-fine-id="${fine.id}">Mark as Paid</button>` : ''}</td>
                    </tr>
                `).join('');
                document.querySelectorAll('.mark-paid-btn').forEach(btn => {
                    btn.addEventListener('click', () => {
                        fetch('api.php?action=markFinePaid', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ fineId: btn.dataset.fineId })
                        })
                            .then(response => response.json())
                            .then(data => {
                                alert(data.success ? data.message : data.error);
                                if (data.success) window.location.reload();
                            });
                        });
                    });
                });
    }
    // Manage users
    const usersTable = document.getElementById('usersTable');
    if (usersTable) {
        fetch('api.php?action=getAllUsers')
            .then(response => response.json())
            .then(data => {
                usersTable.innerHTML = data.map(user => `
                    <tr>
                        <td><img src="${user.profilePicture || 'images/placeholder.png'}" alt="Profile Picture" style="width: 50px; height: 50px; object-fit: cover;"></td>
                        <td>${user.fullName}</td>
                        <td>${user.username}</td>
                        <td>${user.email}</td>
                        <td>${user.userType}</td>
                        <td>${user.role || '-'}</td>
                        <td>${user.level || '-'}</td>
                        <td>${user.approved ? 'Approved' : 'Pending'}</td>
                        <td>
                            ${!user.approved ? `<button class="btn approve-user-btn" data-user-id="${user.id}">Approve</button>` : ''}
                            <button class="btn delete-user-btn" data-user-id="${user.id}">Delete</button>
                        </td>
                    </tr>
                `).join('');
                document.querySelectorAll('.approve-user-btn').forEach(btn => {
                    btn.addEventListener('click', () => {
                        fetch('api.php?action=approveUser', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ userId: btn.dataset.userId })
                        })
                            .then(response => response.json())
                            .then(data => {
                                alert(data.success ? data.message : data.error);
                                if (data.success) window.location.reload();
                            });
                    });
                });
                document.querySelectorAll('.delete-user-btn').forEach(btn => {
                    btn.addEventListener('click', () => {
                        if (confirm('Are you sure you want to delete this user?')) {
                            fetch('api.php?action=deleteUser', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify({ userId: btn.dataset.userId })
                            })
                                .then(response => response.json())
                                .then(data => {
                                    alert(data.success ? data.message : data.error);
                                    if (data.success) window.location.reload();
                                });
                        }
                    });
                });
            });
    }
    // Manage borrowings
    const borrowingsManageTable = document.getElementById('borrowingsManageTable');
    if (borrowingsManageTable) {
        fetch('api.php?action=checkOverdue')
            .then(() => fetch('api.php?action=getAllBorrowings'))
            .then(response => response.json())
            .then(data => {
                if (data.error) {
                    alert(data.error);
                    return;
                }
                borrowingsManageTable.innerHTML = data.map(borrowing => `
                    <tr>
                        <td>${borrowing.id}</td>
                        <td>${borrowing.username}</td>
                        <td>${borrowing.title}</td>
                        <td>${borrowing.borrowDate}</td>
                        <td>${borrowing.dueDate}</td>
                        <td>${borrowing.returnDate || 'Not Returned'}</td>
                        <td>${!borrowing.returnDate ? `<button class="btn return-btn" data-borrowing-id="${borrowing.id}">Return</button>` : ''}</td>
                    </tr>
                `).join('');
                document.querySelectorAll('.return-btn').forEach(btn => {
                    btn.addEventListener('click', () => {
                        fetch('api.php?action=returnBookLibrarian', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ borrowingId: btn.dataset.borrowingId })
                        })
                            .then(response => response.json())
                            .then(data => {
                                alert(data.success ? data.message : data.error);
                                if (data.success) loadBorrowingsTable();
                            });
                    });
                });
            });
    }
    // Add book form handling
    const addBookForm = document.getElementById('addBookForm');
    if (addBookForm) {
        addBookForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const formData = new FormData(addBookForm);
            const bookData = {
                title: formData.get('title'),
                author: formData.get('author'),
                isbn: formData.get('isbn'),
                publication_year: formData.get('publication_year'),
                category: formData.get('category')
            };
            try {
                const response = await fetch('api.php?action=addBook', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(bookData)
                });
                const result = await response.json();
                if (result.success) {
                    alert('Book added successfully');
                    loadBooks();
                    loadBooksTable();
                    addBookForm.reset();
                } else {
                    alert(result.error || 'Failed to add book');
                }
            } catch (error) {
                console.error('Add book error:', error);
                alert('Error adding book: ' + error.message);
            }
        });
    }
    // Load books table for management
    const booksTable = document.getElementById('booksTable');
    const loadBooksTable = () => {
        if (booksTable) {
            fetch('api.php?action=getAllBooks')
                .then(response => response.json())
                .then(data => {
                    booksTable.innerHTML = data.map(book => `
                        <tr>
                            <td>${book.title}</td>
                            <td>${book.author}</td>
                            <td>${book.isbn}</td>
                            <td>${book.publication_year}</td>
                            <td>${book.category}</td>
                            <td>${book.available ? 'Yes' : 'No'}</td>
                            <td>
                                <button class="btn edit-book-btn" data-book-id="${book.id}" data-title="${book.title}" data-author="${book.author}" data-isbn="${book.isbn}" data-publication-year="${book.publication_year}" data-category="${book.category}">Edit</button>
                                <button class="btn delete-book-btn" data-book-id="${book.id}">Delete</button>
                            </td>
                        </tr>
                    `).join('');
                    // Edit book modal handling
                    const modal = document.getElementById('editBookModal');
                    const closeBtn = document.querySelector('.modal .close');
                    document.querySelectorAll('.edit-book-btn').forEach(btn => {
                        btn.addEventListener('click', () => {
                            document.getElementById('editBookId').value = btn.dataset.bookId;
                            document.getElementById('editTitle').value = btn.dataset.title;
                            document.getElementById('editAuthor').value = btn.dataset.author;
                            document.getElementById('editIsbn').value = btn.dataset.isbn;
                            document.getElementById('editPublicationYear').value = btn.dataset.publicationYear;
                            document.getElementById('editCategory').value = btn.dataset.category;
                            modal.style.display = 'block';
                        });
                    });
                    closeBtn.addEventListener('click', () => {
                        modal.style.display = 'none';
                    });
                    window.addEventListener('click', (event) => {
                        if (event.target === modal) {
                            modal.style.display = 'none';
                        }
                    });
                    // Delete book handling
                    document.querySelectorAll('.delete-book-btn').forEach(btn => {
                        btn.addEventListener('click', () => {
                            if (confirm('Are you sure you want to delete this book?')) {
                                fetch('api.php?action=deleteBook', {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/json' },
                                    body: JSON.stringify({ bookId: btn.dataset.bookId })
                                })
                                    .then(response => response.json())
                                    .then(data => {
                                        alert(data.success ? data.message : data.error);
                                        if (data.success) {
                                            loadBooksTable();
                                            loadBooks();
                                        }
                                    });
                            }
                        });
                    });
                });
        }
    };
    loadBooksTable();
    // Edit book form handling
    const editBookForm = document.getElementById('editBookForm');
    if (editBookForm) {
        editBookForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const formData = new FormData(editBookForm);
            const bookData = {
                bookId: formData.get('bookId'),
                title: formData.get('title'),
                author: formData.get('author'),
                isbn: formData.get('isbn'),
                publication_year: formData.get('publication_year'),
                category: formData.get('category')
            };
            try {
                const response = await fetch('api.php?action=editBook', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(bookData)
                });
                const result = await response.json();
                if (result.success) {
                    alert('Book updated successfully');
                    document.getElementById('editBookModal').style.display = 'none';
                    loadBooksTable();
                    loadBooks();
                    editBookForm.reset();
                } else {
                    alert(result.error || 'Failed to update book');
                }
            } catch (error) {
                console.error('Edit book error:', error);
                alert('Error updating book: ' + error.message);
            }
        });
    }
    // Report generation
    const reportForm = document.getElementById('reportForm');
    const reportTable = document.getElementById('reportTable');
    if (reportForm && reportTable) {
        reportForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const reportType = document.getElementById('reportType').value;
            try {
                const response = await fetch(`api.php?action=generateReport&reportType=${reportType}`);
                const data = await response.json();
                if (data.error) {
                    alert(data.error);
                    return;
                }
                reportTable.innerHTML = `
                    <thead>
                        <tr>
                            ${data.headers.map(header => `<th>${header}</th>`).join('')}
                        </tr>
                    </thead>
                    <tbody>
                        ${data.data.map(row => `
                            <tr>
                                ${Object.values(row).map(value => `<td>${value || '-'}</td>`).join('')}
                            </tr>
                        `).join('')}
                    </tbody>
                `;
            } catch (error) {
                console.error('Report generation error:', error);
                alert('Error generating report: ' + error.message);
            }
        });
    }
});