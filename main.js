/* ========================================
   PeerTutor - Main JavaScript File
   Author: PeerTutor Team
   Version: 1.0.0
======================================== */

// ========================================
// Global Variables and Configuration
// ========================================

const CONFIG = {
    API_URL: 'https://api.peertutor.com/v1',
    APP_NAME: 'PeerTutor',
    VERSION: '1.0.0',
    DEBUG: true,
    SESSION_TIMEOUT: 3600000, // 1 hour in milliseconds
    MAX_FILE_SIZE: 5242880, // 5MB
    ALLOWED_FILE_TYPES: ['image/jpeg', 'image/png', 'image/gif', 'application/pdf'],
    DATE_FORMAT: 'MMM DD, YYYY',
    TIME_FORMAT: 'hh:mm A',
    DATETIME_FORMAT: 'MMM DD, YYYY hh:mm A'
};

// Global state
const AppState = {
    user: null,
    isAuthenticated: false,
    currentPage: window.location.pathname,
    theme: localStorage.getItem('theme') || 'light',
    notifications: [],
    unreadCount: 0,
    loading: false
};

// ========================================
// Utility Functions
// ========================================

/**
 * Console log only in debug mode
 */
function debugLog(...args) {
    if (CONFIG.DEBUG) {
        console.log('[PeerTutor]:', ...args);
    }
}

/**
 * Format date to readable string
 */
function formatDate(date, format = CONFIG.DATE_FORMAT) {
    const d = new Date(date);
    const options = {
        'MMM DD, YYYY': { month: 'short', day: '2-digit', year: 'numeric' },
        'hh:mm A': { hour: '2-digit', minute: '2-digit' },
        'MMM DD, YYYY hh:mm A': { month: 'short', day: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }
    };
    
    return d.toLocaleDateString('en-US', options[format] || options['MMM DD, YYYY']);
}

/**
 * Format time ago
 */
function timeAgo(date) {
    const seconds = Math.floor((new Date() - new Date(date)) / 1000);
    
    const intervals = {
        year: 31536000,
        month: 2592000,
        week: 604800,
        day: 86400,
        hour: 3600,
        minute: 60,
        second: 1
    };
    
    for (const [unit, secondsInUnit] of Object.entries(intervals)) {
        const interval = Math.floor(seconds / secondsInUnit);
        
        if (interval >= 1) {
            return interval === 1 ? `1 ${unit} ago` : `${interval} ${unit}s ago`;
        }
    }
    
    return 'just now';
}

/**
 * Validate email format
 */
function isValidEmail(email) {
    const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return re.test(email);
}

/**
 * Validate password strength
 */
function isStrongPassword(password) {
    const minLength = 8;
    const hasUpperCase = /[A-Z]/.test(password);
    const hasLowerCase = /[a-z]/.test(password);
    const hasNumbers = /\d/.test(password);
    const hasSpecial = /[!@#$%^&*(),.?":{}|<>]/.test(password);
    
    return password.length >= minLength && hasUpperCase && hasLowerCase && hasNumbers && hasSpecial;
}

/**
 * Generate random ID
 */
function generateId(length = 8) {
    return Math.random().toString(36).substring(2, length + 2);
}

/**
 * Debounce function for search inputs
 */
function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func(...args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
}

/**
 * Throttle function for scroll events
 */
function throttle(func, limit) {
    let inThrottle;
    return function(...args) {
        if (!inThrottle) {
            func.apply(this, args);
            inThrottle = true;
            setTimeout(() => inThrottle = false, limit);
        }
    };
}

/**
 * Sanitize HTML to prevent XSS
 */
function sanitizeHTML(str) {
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

/**
 * Copy text to clipboard
 */
async function copyToClipboard(text) {
    try {
        await navigator.clipboard.writeText(text);
        showNotification('Copied to clipboard!', 'success');
        return true;
    } catch (err) {
        console.error('Failed to copy:', err);
        showNotification('Failed to copy to clipboard', 'error');
        return false;
    }
}

/**
 * Download file
 */
function downloadFile(content, filename, type = 'text/plain') {
    const blob = new Blob([content], { type });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    a.click();
    URL.revokeObjectURL(url);
}

// ========================================
// Notification System
// ========================================

/**
 * Show notification toast
 */
function showNotification(message, type = 'info', duration = 3000) {
    const notification = document.createElement('div');
    notification.className = `notification notification-${type}`;
    notification.innerHTML = `
        <i class="fas ${getNotificationIcon(type)}"></i>
        <span>${message}</span>
        <button class="notification-close" onclick="this.parentElement.remove()">
            <i class="fas fa-times"></i>
        </button>
    `;
    
    document.body.appendChild(notification);
    
    // Add styles if not present
    if (!document.getElementById('notification-styles')) {
        addNotificationStyles();
    }
    
    // Auto remove after duration
    setTimeout(() => {
        notification.classList.add('fade-out');
        setTimeout(() => notification.remove(), 300);
    }, duration);
}

/**
 * Get notification icon based on type
 */
function getNotificationIcon(type) {
    const icons = {
        success: 'fa-check-circle',
        error: 'fa-exclamation-circle',
        warning: 'fa-exclamation-triangle',
        info: 'fa-info-circle'
    };
    return icons[type] || icons.info;
}

/**
 * Add notification styles to document
 */
function addNotificationStyles() {
    const style = document.createElement('style');
    style.id = 'notification-styles';
    style.textContent = `
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            min-width: 300px;
            max-width: 400px;
            padding: 15px 20px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            display: flex;
            align-items: center;
            gap: 12px;
            z-index: 9999;
            animation: slideIn 0.3s ease;
            border-left: 4px solid;
        }
        
        .notification-success {
            border-left-color: #10b981;
        }
        
        .notification-success i:first-child {
            color: #10b981;
        }
        
        .notification-error {
            border-left-color: #ef4444;
        }
        
        .notification-error i:first-child {
            color: #ef4444;
        }
        
        .notification-warning {
            border-left-color: #f59e0b;
        }
        
        .notification-warning i:first-child {
            color: #f59e0b;
        }
        
        .notification-info {
            border-left-color: #3b82f6;
        }
        
        .notification-info i:first-child {
            color: #3b82f6;
        }
        
        .notification-close {
            margin-left: auto;
            background: none;
            border: none;
            cursor: pointer;
            color: #6b7280;
            font-size: 1rem;
            padding: 0;
        }
        
        .notification-close:hover {
            color: #1f2937;
        }
        
        .fade-out {
            animation: fadeOut 0.3s ease forwards;
        }
        
        @keyframes slideIn {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
        
        @keyframes fadeOut {
            from {
                transform: translateX(0);
                opacity: 1;
            }
            to {
                transform: translateX(100%);
                opacity: 0;
            }
        }
    `;
    document.head.appendChild(style);
}

// ========================================
// Loading State Management
// ========================================

/**
 * Show loading spinner
 */
function showLoading(target = 'body') {
    AppState.loading = true;
    
    const loadingEl = document.createElement('div');
    loadingEl.className = 'loading-overlay';
    loadingEl.id = 'loading-overlay';
    loadingEl.innerHTML = `
        <div class="loading-spinner">
            <div class="spinner"></div>
            <p>Loading...</p>
        </div>
    `;
    
    document.querySelector(target).appendChild(loadingEl);
    
    // Add styles if not present
    if (!document.getElementById('loading-styles')) {
        addLoadingStyles();
    }
}

/**
 * Hide loading spinner
 */
function hideLoading() {
    AppState.loading = false;
    const loadingEl = document.getElementById('loading-overlay');
    if (loadingEl) {
        loadingEl.remove();
    }
}

/**
 * Add loading styles
 */
function addLoadingStyles() {
    const style = document.createElement('style');
    style.id = 'loading-styles';
    style.textContent = `
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(255, 255, 255, 0.8);
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 10000;
            backdrop-filter: blur(3px);
        }
        
        .loading-spinner {
            text-align: center;
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
        }
        
        .spinner {
            width: 50px;
            height: 50px;
            border: 4px solid #f3f3f3;
            border-top: 4px solid #4f46e5;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 0 auto 15px;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .loading-spinner p {
            color: #4f46e5;
            font-weight: 500;
            margin: 0;
        }
    `;
    document.head.appendChild(style);
}

// ========================================
// Authentication Functions
// ========================================

/**
 * Check if user is authenticated
 */
function checkAuth() {
    const user = localStorage.getItem('user') || sessionStorage.getItem('user');
    if (user) {
        try {
            AppState.user = JSON.parse(user);
            AppState.isAuthenticated = true;
            updateUIForAuth();
            return true;
        } catch (e) {
            console.error('Failed to parse user data:', e);
            logout();
            return false;
        }
    }
    return false;
}

/**
 * Login user
 */
async function login(email, password, remember = false) {
    try {
        showLoading();
        
        // Simulate API call (replace with actual API)
        const response = await mockLoginAPI(email, password);
        
        if (response.success) {
            const userData = response.user;
            
            if (remember) {
                localStorage.setItem('user', JSON.stringify(userData));
            } else {
                sessionStorage.setItem('user', JSON.stringify(userData));
            }
            
            AppState.user = userData;
            AppState.isAuthenticated = true;
            
            showNotification('Login successful! Redirecting...', 'success');
            
            setTimeout(() => {
                window.location.href = 'dashboard.html';
            }, 1500);
        } else {
            showNotification(response.message || 'Login failed', 'error');
        }
    } catch (error) {
        console.error('Login error:', error);
        showNotification('An error occurred during login', 'error');
    } finally {
        hideLoading();
    }
}

/**
 * Mock login API (replace with actual API)
 */
function mockLoginAPI(email, password) {
    return new Promise((resolve) => {
        setTimeout(() => {
            if (email === 'demo@peertutor.com' && password === 'demo123') {
                resolve({
                    success: true,
                    user: {
                        id: 1,
                        name: 'Demo User',
                        email: 'demo@peertutor.com',
                        role: 'student',
                        avatar: null,
                        createdAt: new Date().toISOString()
                    }
                });
            } else {
                resolve({
                    success: false,
                    message: 'Invalid email or password'
                });
            }
        }, 1000);
    });
}

/**
 * Register new user
 */
async function register(userData) {
    try {
        showLoading();
        
        // Validate data
        if (!isValidEmail(userData.email)) {
            showNotification('Please enter a valid email', 'error');
            return false;
        }
        
        if (!isStrongPassword(userData.password)) {
            showNotification('Password must be at least 8 characters with uppercase, lowercase, number, and special character', 'error');
            return false;
        }
        
        // Simulate API call (replace with actual API)
        const response = await mockRegisterAPI(userData);
        
        if (response.success) {
            showNotification('Registration successful! Please login.', 'success');
            setTimeout(() => {
                window.location.href = 'login.html';
            }, 1500);
            return true;
        } else {
            showNotification(response.message || 'Registration failed', 'error');
            return false;
        }
    } catch (error) {
        console.error('Registration error:', error);
        showNotification('An error occurred during registration', 'error');
        return false;
    } finally {
        hideLoading();
    }
}

/**
 * Mock register API
 */
function mockRegisterAPI(userData) {
    return new Promise((resolve) => {
        setTimeout(() => {
            resolve({
                success: true,
                message: 'Registration successful'
            });
        }, 1000);
    });
}

/**
 * Logout user
 */
function logout() {
    localStorage.removeItem('user');
    sessionStorage.removeItem('user');
    AppState.user = null;
    AppState.isAuthenticated = false;
    
    showNotification('Logged out successfully', 'success');
    
    setTimeout(() => {
        window.location.href = 'index.html';
    }, 1500);
}

/**
 * Update UI based on authentication status
 */
function updateUIForAuth() {
    // Update navigation if user is logged in
    const navLinks = document.querySelector('.nav-links');
    if (navLinks && AppState.user) {
        const loginBtn = navLinks.querySelector('.btn-outline');
        const signupBtn = navLinks.querySelector('.btn-primary');
        
        if (loginBtn) loginBtn.style.display = 'none';
        if (signupBtn) signupBtn.style.display = 'none';
        
        // Add user menu if not present
        if (!navLinks.querySelector('.user-menu')) {
            const userMenu = createUserMenu();
            navLinks.appendChild(userMenu);
        }
    }
}

/**
 * Create user menu element
 */
function createUserMenu() {
    const menu = document.createElement('div');
    menu.className = 'user-menu';
    menu.innerHTML = `
        <div class="user-avatar">
            ${AppState.user?.name?.charAt(0) || 'U'}
        </div>
        <i class="fas fa-chevron-down"></i>
        <div class="dropdown-menu">
            <a href="profile.html"><i class="fas fa-user"></i> Profile</a>
            <a href="dashboard.html"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
            <a href="settings.html"><i class="fas fa-cog"></i> Settings</a>
            <hr>
            <a href="#" onclick="logout()"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </div>
    `;
    
    menu.addEventListener('click', toggleDropdown);
    return menu;
}

// ========================================
// Dropdown Menu Functions
// ========================================

/**
 * Toggle dropdown menu
 */
function toggleDropdown(event) {
    event.stopPropagation();
    const dropdown = this.querySelector('.dropdown-menu');
    dropdown.classList.toggle('active');
}

// Close dropdown when clicking outside
document.addEventListener('click', function() {
    const dropdowns = document.querySelectorAll('.dropdown-menu');
    dropdowns.forEach(dropdown => {
        dropdown.classList.remove('active');
    });
});

// ========================================
// Mobile Menu Functions
// ========================================

/**
 * Toggle mobile menu
 */
function toggleMobileMenu() {
    const navLinks = document.getElementById('navLinks');
    navLinks.classList.toggle('active');
    
    // Toggle menu icon
    const icon = document.querySelector('.mobile-menu i');
    if (icon) {
        icon.classList.toggle('fa-bars');
        icon.classList.toggle('fa-times');
    }
}

// Close mobile menu when clicking outside
document.addEventListener('click', function(event) {
    const navLinks = document.getElementById('navLinks');
    const mobileMenu = document.querySelector('.mobile-menu');
    
    if (navLinks && mobileMenu && !navLinks.contains(event.target) && !mobileMenu.contains(event.target)) {
        navLinks.classList.remove('active');
        const icon = mobileMenu.querySelector('i');
        if (icon) {
            icon.classList.add('fa-bars');
            icon.classList.remove('fa-times');
        }
    }
});

// ========================================
// Modal Functions
// ========================================

/**
 * Open modal
 */
function openModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
    }
}

/**
 * Close modal
 */
function closeModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.remove('active');
        document.body.style.overflow = '';
    }
}

/**
 * Close all modals
 */
function closeAllModals() {
    document.querySelectorAll('.modal').forEach(modal => {
        modal.classList.remove('active');
    });
    document.body.style.overflow = '';
}

// Close modal when clicking outside
document.addEventListener('click', function(event) {
    if (event.target.classList.contains('modal')) {
        closeAllModals();
    }
});

// Close modal with Escape key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeAllModals();
    }
});

// ========================================
// Form Validation Functions
// ========================================

/**
 * Validate form field
 */
function validateField(input) {
    const value = input.value.trim();
    const type = input.type;
    const name = input.name;
    
    let isValid = true;
    let errorMessage = '';
    
    if (input.required && !value) {
        isValid = false;
        errorMessage = 'This field is required';
    } else if (type === 'email' && value && !isValidEmail(value)) {
        isValid = false;
        errorMessage = 'Please enter a valid email address';
    } else if (type === 'password' && value && value.length < 6) {
        isValid = false;
        errorMessage = 'Password must be at least 6 characters';
    } else if (name === 'confirmPassword' && value) {
        const password = document.querySelector('[name="password"]')?.value;
        if (value !== password) {
            isValid = false;
            errorMessage = 'Passwords do not match';
        }
    }
    
    // Update UI
    const formGroup = input.closest('.form-group');
    if (formGroup) {
        if (!isValid) {
            input.classList.add('error');
            
            let errorDiv = formGroup.querySelector('.error-message');
            if (!errorDiv) {
                errorDiv = document.createElement('div');
                errorDiv.className = 'error-message';
                formGroup.appendChild(errorDiv);
            }
            errorDiv.textContent = errorMessage;
        } else {
            input.classList.remove('error');
            const errorDiv = formGroup.querySelector('.error-message');
            if (errorDiv) {
                errorDiv.remove();
            }
        }
    }
    
    return isValid;
}

/**
 * Validate entire form
 */
function validateForm(form) {
    const inputs = form.querySelectorAll('input, select, textarea');
    let isValid = true;
    
    inputs.forEach(input => {
        if (!validateField(input)) {
            isValid = false;
        }
    });
    
    return isValid;
}

// Add real-time validation
document.addEventListener('input', function(event) {
    const input = event.target;
    if (input.closest('form')) {
        validateField(input);
    }
});

// ========================================
// Search Functions
// ========================================

/**
 * Search tutors (debounced)
 */
const searchTutors = debounce(async function(query) {
    if (query.length < 2) return;
    
    showLoading();
    
    try {
        // Simulate API call
        const results = await mockSearchAPI(query);
        displaySearchResults(results);
    } catch (error) {
        console.error('Search error:', error);
        showNotification('Search failed', 'error');
    } finally {
        hideLoading();
    }
}, 300);

/**
 * Mock search API
 */
function mockSearchAPI(query) {
    return new Promise((resolve) => {
        setTimeout(() => {
            const results = [
                { id: 1, name: 'Sarah Chen', subject: 'Mathematics', rating: 4.9 },
                { id: 2, name: 'James Wilson', subject: 'Physics', rating: 4.8 },
                { id: 3, name: 'Emily Rodriguez', subject: 'Computer Science', rating: 5.0 }
            ];
            resolve(results.filter(r => 
                r.name.toLowerCase().includes(query.toLowerCase()) ||
                r.subject.toLowerCase().includes(query.toLowerCase())
            ));
        }, 500);
    });
}

/**
 * Display search results
 */
function displaySearchResults(results) {
    const container = document.getElementById('searchResults');
    if (!container) return;
    
    if (results.length === 0) {
        container.innerHTML = '<p class="no-results">No tutors found</p>';
        return;
    }
    
    container.innerHTML = results.map(result => `
        <div class="search-result-item" onclick="viewTutor(${result.id})">
            <div class="result-info">
                <h4>${result.name}</h4>
                <p>${result.subject} • ⭐ ${result.rating}</p>
            </div>
            <i class="fas fa-chevron-right"></i>
        </div>
    `).join('');
}

// ========================================
// Theme Functions
// ========================================

/**
 * Toggle theme
 */
function toggleTheme() {
    const newTheme = AppState.theme === 'light' ? 'dark' : 'light';
    setTheme(newTheme);
}

/**
 * Set theme
 */
function setTheme(theme) {
    AppState.theme = theme;
    localStorage.setItem('theme', theme);
    
    if (theme === 'dark') {
        document.body.classList.add('dark-theme');
    } else {
        document.body.classList.remove('dark-theme');
    }
}

// Initialize theme
function initTheme() {
    setTheme(AppState.theme);
}

// ========================================
// Scroll Functions
// ========================================

/**
 * Smooth scroll to element
 */
function scrollToElement(elementId, offset = 0) {
    const element = document.getElementById(elementId);
    if (element) {
        const y = element.getBoundingClientRect().top + window.pageYOffset + offset;
        window.scrollTo({ top: y, behavior: 'smooth' });
    }
}

/**
 * Scroll to top
 */
function scrollToTop() {
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

// Show/hide back to top button based on scroll
const handleScroll = throttle(function() {
    const backToTopBtn = document.getElementById('backToTop');
    if (backToTopBtn) {
        if (window.scrollY > 300) {
            backToTopBtn.classList.add('visible');
        } else {
            backToTopBtn.classList.remove('visible');
        }
    }
}, 200);

window.addEventListener('scroll', handleScroll);

// ========================================
// Image Upload Functions
// ========================================

/**
 * Handle image upload
 */
async function handleImageUpload(file, type = 'avatar') {
    if (!file) return null;
    
    // Validate file size
    if (file.size > CONFIG.MAX_FILE_SIZE) {
        showNotification('File size must be less than 5MB', 'error');
        return null;
    }
    
    // Validate file type
    if (!CONFIG.ALLOWED_FILE_TYPES.includes(file.type)) {
        showNotification('File type not allowed', 'error');
        return null;
    }
    
    // Create form data
    const formData = new FormData();
    formData.append('file', file);
    formData.append('type', type);
    
    showLoading();
    
    try {
        // Simulate upload
        const url = await mockUploadAPI(formData);
        showNotification('Upload successful!', 'success');
        return url;
    } catch (error) {
        console.error('Upload error:', error);
        showNotification('Upload failed', 'error');
        return null;
    } finally {
        hideLoading();
    }
}

/**
 * Mock upload API
 */
function mockUploadAPI(formData) {
    return new Promise((resolve) => {
        setTimeout(() => {
            resolve('https://via.placeholder.com/150');
        }, 1500);
    });
}

// ========================================
// Data Persistence Functions
// ========================================

/**
 * Save data to local storage
 */
function saveToStorage(key, data) {
    try {
        localStorage.setItem(key, JSON.stringify(data));
        return true;
    } catch (error) {
        console.error('Failed to save to storage:', error);
        return false;
    }
}

/**
 * Load data from local storage
 */
function loadFromStorage(key, defaultValue = null) {
    try {
        const data = localStorage.getItem(key);
        return data ? JSON.parse(data) : defaultValue;
    } catch (error) {
        console.error('Failed to load from storage:', error);
        return defaultValue;
    }
}

/**
 * Remove data from local storage
 */
function removeFromStorage(key) {
    try {
        localStorage.removeItem(key);
        return true;
    } catch (error) {
        console.error('Failed to remove from storage:', error);
        return false;
    }
}

// ========================================
// Analytics Functions
// ========================================

/**
 * Track page view
 */
function trackPageView(page) {
    debugLog('Page view:', page);
    // Implement actual analytics tracking here
}

/**
 * Track event
 */
function trackEvent(category, action, label = null) {
    debugLog('Event:', { category, action, label });
    // Implement actual analytics tracking here
}

// ========================================
// Initialization
// ========================================

/**
 * Initialize app
 */
function initApp() {
    debugLog('Initializing PeerTutor v' + CONFIG.VERSION);
    
    // Check authentication
    checkAuth();
    
    // Initialize theme
    initTheme();
    
    // Track page view
    trackPageView(window.location.pathname);
    
    // Add back to top button
    addBackToTopButton();
    
    // Initialize tooltips
    initTooltips();
    
    debugLog('App initialized successfully');
}

/**
 * Add back to top button
 */
function addBackToTopButton() {
    const btn = document.createElement('button');
    btn.id = 'backToTop';
    btn.innerHTML = '<i class="fas fa-arrow-up"></i>';
    btn.onclick = scrollToTop;
    document.body.appendChild(btn);
    
    // Add styles
    const style = document.createElement('style');
    style.textContent = `
        #backToTop {
            position: fixed;
            bottom: 30px;
            right: 30px;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: #4f46e5;
            color: white;
            border: none;
            cursor: pointer;
            display: none;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.4);
            transition: all 0.3s ease;
            z-index: 99;
        }
        
        #backToTop:hover {
            background: #4338ca;
            transform: translateY(-3px);
            box-shadow: 0 6px 16px rgba(79, 70, 229, 0.5);
        }
        
        #backToTop.visible {
            display: flex;
        }
        
        @media (max-width: 768px) {
            #backToTop {
                bottom: 20px;
                right: 20px;
                width: 40px;
                height: 40px;
                font-size: 1rem;
            }
        }
    `;
    document.head.appendChild(style);
}

/**
 * Initialize tooltips
 */
function initTooltips() {
    const tooltips = document.querySelectorAll('[data-tooltip]');
    tooltips.forEach(element => {
        element.addEventListener('mouseenter', showTooltip);
        element.addEventListener('mouseleave', hideTooltip);
    });
}

/**
 * Show tooltip
 */
function showTooltip(event) {
    const element = event.target;
    const text = element.getAttribute('data-tooltip');
    
    const tooltip = document.createElement('div');
    tooltip.className = 'tooltip-popup';
    tooltip.textContent = text;
    
    const rect = element.getBoundingClientRect();
    tooltip.style.top = rect.top - 30 + 'px';
    tooltip.style.left = rect.left + rect.width / 2 + 'px';
    
    document.body.appendChild(tooltip);
    
    element._tooltip = tooltip;
}

/**
 * Hide tooltip
 */
function hideTooltip(event) {
    const element = event.target;
    if (element._tooltip) {
        element._tooltip.remove();
        element._tooltip = null;
    }
}

// ========================================
// Event Listeners
// ========================================

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', initApp);

// Handle page visibility change
document.addEventListener('visibilitychange', function() {
    if (!document.hidden) {
        debugLog('App resumed');
        // Refresh data or check auth
        checkAuth();
    }
});

// Handle online/offline status
window.addEventListener('online', function() {
    showNotification('You are back online!', 'success');
});

window.addEventListener('offline', function() {
    showNotification('You are offline. Some features may be unavailable.', 'warning');
});

// ========================================
// Export functions for global use
// ========================================

// Make functions available globally
window.PeerTutor = {
    // Core
    debugLog,
    showNotification,
    showLoading,
    hideLoading,
    
    // Auth
    login,
    register,
    logout,
    checkAuth,
    
    // UI
    openModal,
    closeModal,
    closeAllModals,
    toggleMobileMenu,
    toggleTheme,
    scrollToTop,
    scrollToElement,
    
    // Utils
    formatDate,
    timeAgo,
    copyToClipboard,
    downloadFile,
    generateId,
    isValidEmail,
    isStrongPassword,
    
    // Search
    searchTutors,
    
    // Data
    saveToStorage,
    loadFromStorage,
    removeFromStorage,
    
    // Analytics
    trackEvent,
    trackPageView
};

// Export specific functions for convenience
window.showNotification = showNotification;
window.openModal = openModal;
window.closeModal = closeModal;
window.logout = logout;
window.scrollToTop = scrollToTop;
window.copyToClipboard = copyToClipboard;

// ========================================
// Error Handling
// ========================================

// Global error handler
window.addEventListener('error', function(event) {
    console.error('Global error:', event.error);
    showNotification('An error occurred. Please try again.', 'error');
    trackEvent('Error', 'uncaught', event.message);
});

// Promise rejection handler
window.addEventListener('unhandledrejection', function(event) {
    console.error('Unhandled promise rejection:', event.reason);
    showNotification('An error occurred. Please try again.', 'error');
    trackEvent('Error', 'unhandledRejection', event.reason?.message);
});