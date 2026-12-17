/* --------------------------------------------------
   Dameosai - Authentication Actions & Validations Script
   -------------------------------------------------- */

// Dynamic reCAPTCHA Renderer (Handles multi-step wizards & delayed display)
window.renderStepRecaptcha = function(containerId) {
    const el = document.getElementById(containerId);
    if (!el || el.dataset.rendered === "true") return;

    function tryRender() {
        if (!el || el.dataset.rendered === "true") return true;
        if (window.grecaptcha && typeof grecaptcha.render === 'function') {
            try {
                const sitekey = el.getAttribute('data-sitekey');
                if (sitekey && el.querySelectorAll('iframe').length === 0) {
                    grecaptcha.render(el, { 'sitekey': sitekey });
                    el.dataset.rendered = "true";
                    return true;
                }
            } catch (err) {}
        }
        return false;
    }

    if (!tryRender()) {
        let count = 0;
        const timer = setInterval(function() {
            count++;
            if (tryRender() || count > 30) {
                clearInterval(timer);
            }
        }, 150);
    }
};

// Password Visiblity Toggler
function initPasswordToggle() {
    const toggles = document.querySelectorAll('.password-toggle');
    toggles.forEach(toggle => {
        toggle.addEventListener('click', () => {
            const input = toggle.parentElement.querySelector('input');
            const icon = toggle.querySelector('iconify-icon');
            if (input && icon) {
                if (input.type === 'password') {
                    input.type = 'text';
                    icon.setAttribute('icon', 'mdi:eye-off-outline');
                } else {
                    input.type = 'password';
                    icon.setAttribute('icon', 'mdi:eye-outline');
                }
            }
        });
    });
}

// Client-side validation helper
function validateEmail(email) {
    const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return re.test(String(email).toLowerCase());
}

// Premium transition helper to smoothly animate step updates
function transitionSteps(oldStepEl, newStepEl, callback) {
    if (oldStepEl === newStepEl) {
        if (callback) callback();
        return;
    }

    if (oldStepEl) {
        // Fade out & slide out old step
        oldStepEl.style.transition = 'opacity 0.15s ease-out, transform 0.15s ease-out';
        oldStepEl.style.opacity = '0';
        oldStepEl.style.transform = 'translateY(-6px)';
        
        setTimeout(() => {
            oldStepEl.classList.add('hidden');
            showNewStep();
        }, 150);
    } else {
        showNewStep();
    }

    function showNewStep() {
        if (newStepEl) {
            newStepEl.classList.remove('hidden');
            newStepEl.style.transition = 'none';
            newStepEl.style.opacity = '0';
            newStepEl.style.transform = 'translateY(6px)';
            
            // Force browser reflow to apply 'none' transition state
            newStepEl.offsetHeight;
            
            newStepEl.style.transition = 'opacity 0.2s ease-in, transform 0.2s ease-in';
            newStepEl.style.opacity = '1';
            newStepEl.style.transform = 'translateY(0)';
            if (typeof window.renderVisibleRecaptchas === 'function') {
                setTimeout(window.renderVisibleRecaptchas, 50);
            }
        }
        if (callback) callback();
    }
}

// Multi-step Signup Form Wizard
function initMultiStepSignup() {
    const signupForm = document.getElementById('signup-form');
    if (!signupForm) return;

    const steps = Array.from(document.querySelectorAll('.signup-step'));
    if (steps.length === 0) return;

    let currentStep = 1;

    // Define transition function locally
    function goToStep(step) {
        if (step > currentStep) {
            // validate current step before proceeding forward
            if (!validateStep(currentStep)) return;
        }
        
        clearAlert();

        const oldStepEl = steps[currentStep - 1];
        const newStepEl = steps[step - 1];

        transitionSteps(oldStepEl, newStepEl, () => {
            currentStep = step;
            updateProgressIndicator(step);
            if (step === 3 && typeof window.renderStepRecaptcha === 'function') {
                window.renderStepRecaptcha('signup-recaptcha-box');
            }
        });
    }

    // Expose to window context for inline onclick handlers
    window.goToStep = goToStep;


    function showAlert(msg) {
        let alertBox = document.getElementById("signup-step-alert");
        if (!alertBox) {
            alertBox = document.createElement("div");
            alertBox.id = "signup-step-alert";
            alertBox.className = "auth-notice auth-notice-error";
            alertBox.setAttribute('role', 'alert');
            alertBox.setAttribute('aria-live', 'assertive');
            const icon = document.createElement('span');
            icon.className = 'iconify auth-notice-icon';
            icon.dataset.icon = 'solar:danger-triangle-bold';
            icon.setAttribute('aria-hidden', 'true');
            const message = document.createElement('p');
            alertBox.append(icon, message);
            alertBox.dataset.messageTarget = 'true';
        }
        alertBox.querySelector('[data-message-target="true"]').textContent = msg;
        signupForm.parentNode.insertBefore(alertBox, signupForm);
        alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function clearAlert() {
        const alertBox = document.getElementById("signup-step-alert");
        if (alertBox) alertBox.remove();
    }

    function validateStep(step) {
        clearAlert();
        if (step === 1) {
            const firstName = document.getElementById("signup-firstname");
            const lastName = document.getElementById("signup-lastname");
            firstName.classList.remove('error');
            lastName.classList.remove('error');

            if (firstName.value.trim().length < 1 || firstName.value.trim().length > 80) {
                firstName.classList.add('error');
                showAlert("First name must be between 1 and 80 characters.");
                return false;
            }
            if (lastName.value.trim().length < 1 || lastName.value.trim().length > 80) {
                lastName.classList.add('error');
                showAlert("Last name must be between 1 and 80 characters.");
                return false;
            }
        } else if (step === 2) {
            const username = document.getElementById("signup-name");
            const email = document.getElementById("signup-email");
            const isCompany = document.getElementById("is_company");
            const companyName = document.getElementById("signup-company");
            
            username.classList.remove('error');
            email.classList.remove('error');
            companyName.classList.remove('error');

            const usernameRegExp = /^[A-Za-z0-9][A-Za-z0-9._-]{2,29}$/;
            if (!usernameRegExp.test(username.value.trim())) {
                username.classList.add('error');
                showAlert("Username must be 3-30 characters and use letters, numbers, dots, underscores, or hyphens.");
                return false;
            }
            
            if (!validateEmail(email.value.trim())) {
                email.classList.add('error');
                showAlert("Please enter a valid email address.");
                return false;
            }

            if (isCompany.checked && companyName.value.trim().length === 0) {
                companyName.classList.add('error');
                showAlert("Please enter your company name.");
                return false;
            }
        }
        return true;
    }

    function updateProgressIndicator(step) {
        for (let i = 1; i <= 3; i++) {
            const indicator = document.getElementById(`indicator-step-${i}`);
            if (!indicator) continue;
            
            const spans = indicator.getElementsByTagName("span");
            if (spans.length < 2) continue;
            const circle = spans[0];
            const label = spans[1];
            
            const line = document.getElementById(`line-step-${i - 1}`);
            
            if (line) {
                if (i <= step) {
                    line.classList.remove('bg-[#e0e0e0]', 'dark:bg-[#333333]');
                    line.classList.add('bg-[#0066cc]');
                } else {
                    line.classList.remove('bg-[#0066cc]');
                    line.classList.add('bg-[#e0e0e0]', 'dark:bg-[#333333]');
                }
            }
            
            if (i < step) {
                circle.className = "w-6 h-6 rounded-full bg-emerald-500 text-white flex items-center justify-center text-xs font-semibold shadow-sm transition-all duration-300";
                circle.innerHTML = `<span class="iconify text-sm" data-icon="solar:check-circle-bold"></span>`;
                label.className = "text-[9px] font-semibold uppercase tracking-widest text-emerald-500 transition-all duration-300";
            } else if (i === step) {
                circle.className = "w-6 h-6 rounded-full bg-[#0066cc] text-white flex items-center justify-center text-xs font-semibold shadow-md transition-all duration-300";
                circle.innerHTML = i;
                label.className = "text-[9px] font-semibold uppercase tracking-widest text-[#0066cc] transition-all duration-300";
            } else {
                circle.className = "w-6 h-6 rounded-full bg-[#fafafc] dark:bg-[#2a2a2c] text-[#7a7a7a] border border-[#e0e0e0] dark:border-[#333333] flex items-center justify-center text-xs font-semibold transition-all duration-300";
                circle.innerHTML = i;
                label.className = "text-[9px] font-semibold uppercase tracking-widest text-[#7a7a7a] transition-all duration-300";
            }
        }
    }

    // Toggle company name visibility
    const isCompanyCheckbox = document.getElementById("is_company");
    if (isCompanyCheckbox) {
        isCompanyCheckbox.addEventListener("change", function(e) {
            const container = document.getElementById("company-name-container");
            const input = document.getElementById("signup-company");
            if (e.target.checked) {
                container.classList.remove("hidden");
                input.focus();
            } else {
                container.classList.add("hidden");
                input.value = "";
            }
        });
    }

    // Bind form submit checks
    signupForm.addEventListener('submit', (e) => {
        // Validate password and confirm password in step 3
        const pass = document.getElementById('signup-password');
        const confirm = document.getElementById('signup-confirm');
        pass.classList.remove('error');
        confirm.classList.remove('error');

        const passwordBytes = new TextEncoder().encode(pass.value).length;
        if (passwordBytes < 8 || passwordBytes > 72) {
            e.preventDefault();
            pass.classList.add('error');
            showAlert("Password must be between 8 and 72 bytes.");
            return;
        }

        if (pass.value !== confirm.value) {
            e.preventDefault();
            confirm.classList.add('error');
            showAlert("Passwords do not match.");
            return;
        }

        // Check reCAPTCHA if present
        const recaptchaEl = signupForm.querySelector('#signup-recaptcha-box, .g-recaptcha');
        if (recaptchaEl && typeof grecaptcha !== 'undefined' && typeof grecaptcha.getResponse === 'function') {
            const resp = grecaptcha.getResponse();
            const host = window.location.hostname;
            const isLocal = host === 'localhost' || host === '127.0.0.1' || host.endsWith('.local') || host.endsWith('.test');
            if (!isLocal && !resp) {
                e.preventDefault();
                showAlert("Please complete the 'I'm not a robot' reCAPTCHA verification.");
                return;
            }
        }
    });

    // Enter key transition handler for text inputs
    signupForm.querySelectorAll('input[type="text"], input[type="email"], input[type="password"]').forEach(input => {
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                if (currentStep < 3) {
                    e.preventDefault();
                    goToStep(currentStep + 1);
                }
            }
        });
    });

    goToStep(1);
}


// Forgot Password validation
function initForgotPasswordValidation() {
    const form = document.getElementById('forgot-form');
    if (!form) return;

    form.addEventListener('submit', (e) => {
        const emailInput = document.getElementById('forgot-email');
        emailInput.classList.remove('error');

        if (!validateEmail(emailInput.value.trim())) {
            e.preventDefault();
            emailInput.classList.add('error');
            if (window.showToast) {
                window.showToast("Please enter a valid email address.", "error");
            }
            return;
        }

        // Check reCAPTCHA if present
        const recaptchaEl = form.querySelector('.g-recaptcha');
        if (recaptchaEl && typeof grecaptcha !== 'undefined' && typeof grecaptcha.getResponse === 'function') {
            const resp = grecaptcha.getResponse();
            const host = window.location.hostname;
            const isLocal = host === 'localhost' || host === '127.0.0.1' || host.endsWith('.local') || host.endsWith('.test');
            if (!isLocal && !resp) {
                e.preventDefault();
                if (window.showToast) {
                    window.showToast("Please complete the 'I'm not a robot' reCAPTCHA verification.", "error");
                }
            }
        }
    });
}

// Multi-step Login form handler
function initMultiStepLogin() {
    const steps = Array.from(document.querySelectorAll('.login-step'));
    const prevBtn = document.getElementById('prevBtn');
    const nextBtn = document.getElementById('nextBtn');
    const submitBtn = document.getElementById('submitBtn');
    const usernameInput = document.getElementById('login-email');
    const passwordInput = document.getElementById('login-password');
    const loginForm = document.getElementById('login-form');

    if (!loginForm || steps.length === 0) return;

    let currentStep = 0;

    function showStep(stepIndex) {
        const oldStepEl = steps[currentStep];
        const newStepEl = steps[stepIndex];

        transitionSteps(oldStepEl, newStepEl, () => {
            currentStep = stepIndex;
            if (prevBtn) prevBtn.classList.toggle('hidden', stepIndex === 0);
            if (nextBtn) nextBtn.classList.toggle('hidden', stepIndex !== 0);
            if (submitBtn) submitBtn.classList.toggle('hidden', stepIndex !== 1);
            if (stepIndex === 1 && typeof window.renderStepRecaptcha === 'function') {
                window.renderStepRecaptcha('login-recaptcha-box');
            }
        });
    }

    if (nextBtn) {
        nextBtn.addEventListener('click', () => {
            if (!usernameInput.value.trim()) {
                usernameInput.classList.add('error');
                usernameInput.focus();
                if (window.showToast) window.showToast("Email or username is required.", "error");
                return;
            }

            usernameInput.classList.remove('error');
            showStep(1);
            if (passwordInput) passwordInput.focus();
        });
    }

    if (prevBtn) {
        prevBtn.addEventListener('click', () => {
            showStep(0);
            if (usernameInput) usernameInput.focus();
        });
    }

    // Input error listener
    if (usernameInput) {
        usernameInput.addEventListener('input', () => {
            if (usernameInput.value.trim()) {
                usernameInput.classList.remove('error');
            }
        });

        usernameInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                if (nextBtn) nextBtn.click();
            }
        });
    }

    // Form submit check
    loginForm.addEventListener('submit', (e) => {
        if (currentStep === 0) {
            e.preventDefault();
            nextBtn.click();
        } else if (!passwordInput.value) {
            e.preventDefault();
            passwordInput.classList.add('error');
            if (window.showToast) window.showToast("Password is required.", "error");
        } else {
            // Check reCAPTCHA if present
            const recaptchaEl = loginForm.querySelector('#login-recaptcha-box, .g-recaptcha');
            if (recaptchaEl && typeof grecaptcha !== 'undefined' && typeof grecaptcha.getResponse === 'function') {
                const resp = grecaptcha.getResponse();
                const host = window.location.hostname;
                const isLocal = host === 'localhost' || host === '127.0.0.1' || host.endsWith('.local') || host.endsWith('.test');
                if (!isLocal && !resp) {
                    e.preventDefault();
                    if (window.showToast) {
                        window.showToast("Please complete the 'I'm not a robot' reCAPTCHA verification.", "error");
                    }
                }
            }
        }
    });

    showStep(0);
}

document.addEventListener("DOMContentLoaded", () => {
    initPasswordToggle();
    initMultiStepSignup();
    initForgotPasswordValidation();
    initMultiStepLogin();
    if (typeof window.renderVisibleRecaptchas === 'function') {
        setTimeout(window.renderVisibleRecaptchas, 60);
    }
});
