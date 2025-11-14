// AegisVault Login Page JavaScript
document.addEventListener('DOMContentLoaded', function() {
    // Form elements
    const loginFormElement = document.getElementById('login-form');
    const messageDiv = document.getElementById('message');

    if (window.__LOGIN_ERROR__) {
        showMessage(window.__LOGIN_ERROR__, 'error');
        showToast(window.__LOGIN_ERROR__, 'error');
    }

    // Form validation
    function validateLoginForm() {
        clearMessage();

        const username = document.getElementById('login-username').value.trim();
        const password = document.getElementById('login-password').value;

        if (!username) {
            showMessage('Please enter your username', 'error');
            return false;
        } 

        if (!password) {
            showMessage('Please enter your password', 'error');
            return false;
        }

        return true;
    }

    // Form submission
    loginFormElement.addEventListener('submit', async function(e) {
        e.preventDefault();

        if (!validateLoginForm()) return;

        const formData = new FormData(this);
        formData.append('action', 'login');
        formData.append('transport', 'fetch');

        await submitForm(formData);
    });

    async function submitForm(formData) {
        const submitButton = loginFormElement.querySelector('.auth-submit')
            || loginFormElement.querySelector('button[type="submit"]');

        // Show loading state
        let originalText = '';
        if (submitButton) {
            originalText = submitButton.innerHTML;
            submitButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
            submitButton.disabled = true;
        }

        try {
            clearMessage();

            const response = await fetch('login.php', {
                method: 'POST',
                credentials: 'same-origin',
                body: formData
            });

            const result = await response.json();

            if (result.success) {
                showToast(result.message, 'success');
                clearMessage();

                // Redirect after successful login
                setTimeout(() => {
                    window.location.href = result.redirect || 'dashboard.html';
                }, 800);
            } else {
                showToast(result.message, 'error');
                showMessage(result.message, 'error');
            }
        } catch (error) {
            console.error('Error:', error);
            showMessage('An error occurred. Please try again.', 'error');
        } finally {
            // Reset button state
            if (submitButton) {
                submitButton.innerHTML = originalText;
                submitButton.disabled = false;
            }
        }
    }

    // Message display functions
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
            if (toast.parentNode) toast.remove();
        }, 5000);

        toast.querySelector('.toast-close').addEventListener('click', () => toast.remove());
    }

    function createToastContainer() {
        const container = document.createElement('div');
        container.id = 'toast-container';
        container.className = 'toast-container';
        document.body.appendChild(container);
        return container;
    }

    function showMessage(message, type = 'info') {
        if (!messageDiv) return;

        messageDiv.textContent = message || '';
        messageDiv.className = 'inline-message';

        if (!message) {
            return;
        }

        messageDiv.classList.add('show');
        if (type === 'error') {
            messageDiv.classList.add('error');
        } else if (type === 'success') {
            messageDiv.classList.add('success');
        }
    }

    function clearMessage() {
        if (!messageDiv) return;
        messageDiv.textContent = '';
        messageDiv.className = 'inline-message';
    }

    // Auto-focus first input
    document.getElementById('login-username').focus();

    // Real-time validation feedback
    const inputs = document.querySelectorAll('input');
    inputs.forEach(input => {
        input.addEventListener('blur', function() {
            validateField(this);
        });
    });

    function validateField(field) {
        const value = field.value.trim();
        const fieldName = field.name;

        field.classList.remove('invalid', 'valid');

        if (field.hasAttribute('required') && !value) {
            field.classList.add('invalid');
            return;
        }

        switch (fieldName) {
            case 'username':
                if (value && value.length < 3) {
                    field.classList.add('invalid');
                } else if (value) {
                    field.classList.add('valid');
                }
                break;
            case 'password':
                if (value && value.length < 1) {
                    field.classList.add('invalid');
                } else if (value) {
                    field.classList.add('valid');
                }
                break;
        }
    }

    // Add CSS for validation states
    const style = document.createElement('style');
    style.textContent = `
        .input-group input.valid {
            border-color: #4ade80 !important;
            box-shadow: 0 0 0 3px rgba(74, 222, 128, 0.1) !important;
        }
        .input-group input.invalid {
            border-color: #ef4444 !important;
            box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.1) !important;
        }
    `;
    document.head.appendChild(style);
});
