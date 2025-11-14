// AegisVault Registration JavaScript
document.addEventListener('DOMContentLoaded', function() {
    // DOM elements
    const registerForm = document.getElementById('register-form');
    const usernameInput = document.getElementById('username');
    const emailInput = document.getElementById('email');
    const passwordInput = document.getElementById('password');
    const confirmPasswordInput = document.getElementById('confirm-password');
    const registerBtn = document.getElementById('register-btn');
    const loadingOverlay = document.getElementById('loading-overlay');
    const termsModal = document.getElementById('terms-modal');

    // Form validation
    let passwordValid = false;
    let passwordsMatch = false;

    // Username validation
    usernameInput.addEventListener('blur', function() {
        const username = this.value.trim();
        const statusDiv = document.getElementById('username-status');

        if (username.length < 3) {
            statusDiv.textContent = 'Username must be at least 3 characters';
            statusDiv.className = 'input-status error';
            return;
        }

        if (!/^[a-zA-Z0-9_]+$/.test(username)) {
            statusDiv.textContent = 'Username can only contain letters, numbers, and underscores';
            statusDiv.className = 'input-status error';
            return;
        }

        statusDiv.textContent = '';
        statusDiv.className = 'input-status';
    });

    // Password strength validation
    passwordInput.addEventListener('input', function() {
        const password = this.value;
        updatePasswordStrength(password);
        validatePasswordMatch();
    });

    // Confirm password validation
    confirmPasswordInput.addEventListener('input', validatePasswordMatch);

    // Email validation
    emailInput.addEventListener('blur', function() {
        const email = this.value.trim();
        if (email && !isValidEmail(email)) {
            showToast('Please enter a valid email address', 'error');
        }
    });

    // Form submission
    registerForm.addEventListener('submit', handleRegistration);

    // Hide loading on page load
    hideLoading();

    // Terms modal
    const termsLink = document.getElementById('terms-link');
    if (termsLink) {
        termsLink.addEventListener('click', function(e) {
            e.preventDefault();
            showTerms();
        });
    }

    document.querySelectorAll('.modal-close').forEach(closeBtn => {
        closeBtn.addEventListener('click', function() {
            termsModal.classList.remove('show');
        });
    });

    // Modal close on outside click
    termsModal.addEventListener('click', function(e) {
        if (e.target === termsModal) {
            termsModal.classList.remove('show');
        }
    });



    function updatePasswordStrength(password) {
        const strength = calculatePasswordStrength(password);
        const indicator = document.getElementById('strength-indicator');
        const text = document.getElementById('strength-text');

        indicator.style.width = strength.percentage + '%';
        indicator.className = `strength-fill ${strength.class}`;

        text.textContent = strength.label;
        passwordValid = strength.score >= 60; // Require medium strength or better
    }

    function calculatePasswordStrength(password) {
        let score = 0;
        let feedback = [];

        if (password.length >= 8) score += 25;
        else feedback.push('At least 8 characters');

        if (/[a-z]/.test(password)) score += 20;
        else feedback.push('Lowercase letter');

        if (/[A-Z]/.test(password)) score += 20;
        else feedback.push('Uppercase letter');

        if (/[0-9]/.test(password)) score += 15;
        else feedback.push('Number');

        if (/[^a-zA-Z0-9]/.test(password)) score += 10;
        else feedback.push('Special character');

        if (password.length >= 12) score += 10;

        let label = 'Very Weak';
        let cssClass = 'very-weak';

        if (score >= 90) {
            label = 'Very Strong';
            cssClass = 'very-strong';
        } else if (score >= 80) {
            label = 'Strong';
            cssClass = 'strong';
        } else if (score >= 60) {
            label = 'Medium';
            cssClass = 'medium';
        } else if (score >= 40) {
            label = 'Weak';
            cssClass = 'weak';
        }

        return {
            percentage: Math.min(score, 100),
            label: label,
            class: cssClass,
            score: score,
            feedback: feedback
        };
    }

    function validatePasswordMatch() {
        const password = passwordInput.value;
        const confirmPassword = confirmPasswordInput.value;
        const matchDiv = document.getElementById('password-match');

        if (confirmPassword === '') {
            matchDiv.textContent = '';
            passwordsMatch = false;
            return;
        }

        if (password === confirmPassword) {
            matchDiv.textContent = '✓ Passwords match';
            matchDiv.className = 'input-status success';
            passwordsMatch = true;
        } else {
            matchDiv.textContent = '✗ Passwords do not match';
            matchDiv.className = 'input-status error';
            passwordsMatch = false;
        }
    }

    function isValidEmail(email) {
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return emailRegex.test(email);
    }

    async function handleRegistration(e) {
        e.preventDefault();

        // Validate all fields
        if (!passwordValid) {
            showToast('Please create a stronger password', 'error');
            passwordInput.focus();
            return;
        }

        if (!passwordsMatch) {
            showToast('Passwords do not match', 'error');
            confirmPasswordInput.focus();
            return;
        }

        const termsAccepted = document.getElementById('terms').checked;
        if (!termsAccepted) {
            showToast('Please accept the Terms of Service', 'error');
            return;
        }

        // Show loading
        showLoading();

        // Prepare form data
        const formData = new FormData(registerForm);
        formData.append('action', 'register');

        try {
            const response = await fetch('register.php', {
                method: 'POST',
                credentials: 'same-origin',
                body: formData
            });

            const data = await response.json();

            if (data.success) {
                showToast(data.message, 'success');

                // Redirect to login after success
                setTimeout(() => {
                    window.location.href = data.redirect || 'login.php';
                }, 2000);
            } else {
                showToast(data.message, 'error');
            }
        } catch (error) {
            console.error('Registration error:', error);
            showToast('Registration failed. Please try again.', 'error');
        }

        hideLoading();
    }

    function showLoading() {
        loadingOverlay.classList.add('show');
        registerBtn.disabled = true;
        registerBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Creating Account...';
    }

    function hideLoading() {
        loadingOverlay.classList.remove('show');
        registerBtn.disabled = false;
        registerBtn.innerHTML = '<i class="fas fa-user-plus"></i> Create Account';
    }

    function showToast(message, type = 'info') {
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        toast.innerHTML = `
            <i class="fas fa-${type === 'success' ? 'check-circle' : type === 'error' ? 'exclamation-circle' : 'info-circle'}"></i>
            <div class="toast-content">
                <div class="toast-title">${type.charAt(0).toUpperCase() + type.slice(1)}</div>
                <div class="toast-message">${message}</div>
            </div>
            <button class="toast-close">&times;</button>
        `;

        const container = document.getElementById('toast-container') || createToastContainer();
        container.appendChild(toast);

        // Auto remove after 5 seconds
        setTimeout(() => {
            if (toast.parentNode) {
                toast.remove();
            }
        }, 5000);

        // Close button
        toast.querySelector('.toast-close').addEventListener('click', () => {
            toast.remove();
        });
    }

    function createToastContainer() {
        const container = document.createElement('div');
        container.id = 'toast-container';
        container.className = 'toast-container';
        document.body.appendChild(container);
        return container;
    }

    function showTerms() {
        termsModal.classList.add('show');
    }

    // Keyboard shortcuts
    document.addEventListener('keydown', function(e) {
        // Enter to submit form
        if (e.key === 'Enter' && document.activeElement.tagName !== 'BUTTON') {
            e.preventDefault();
            registerForm.dispatchEvent(new Event('submit'));
        }

        // Escape to close modals
        if (e.key === 'Escape') {
            termsModal.classList.remove('show');
        }
    });
});
