{{-- Skrip modal header (buka/tutup), Edit Profil, OTP perubahan email, dan pratinjau foto. --}}
// Modal Handlers
function openHeaderModal(modalId) {
    // Close dropdown menus
    const userDropdown = document.getElementById('userDropdown');
    const overlay = document.getElementById('dropdownOverlay');
    if (userDropdown) userDropdown.classList.remove('active');
    if (overlay) overlay.classList.remove('active');

    if (modalId === 'settingsModal') loadSettingsForm();

    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.remove('hidden');
    }
}

function closeHeaderModal(modalId) {
    // Menutup Pengaturan tanpa menyimpan: pratinjau tema dikembalikan ke pengaturan tersimpan
    if (modalId === 'settingsModal') window.amsTheme.apply(SETTINGS.saved.theme);

    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.add('hidden');
    }
}

function handleProfileSubmit(e) {
    e.preventDefault();
    const btn = document.getElementById('profileSubmitBtn');
    const msg = document.getElementById('profileFormMessage');
    const requestedEmail = normalizeProfileEmail(document.getElementById('profileEmail').value);

    if (requestedEmail !== PROFILE_ORIGINAL_EMAIL && requestedEmail !== window._verifiedProfileEmail) {
        requestEmailChangeOtp(requestedEmail);
        return;
    }

    btn.disabled = true;
    const uploadingPhoto = document.getElementById('profilePhotoInput').files.length > 0;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin text-xs"></i> ' + (uploadingPhoto ? 'Mengunggah foto...' : 'Menyimpan...');
    msg.classList.add('hidden');

    const formData = new FormData();
    formData.append('_method', 'PATCH');
    formData.append('first_name', document.getElementById('profileFirstName').value);
    formData.append('last_name', document.getElementById('profileLastName').value);
    formData.append('email', document.getElementById('profileEmail').value);
    formData.append('job_title', document.getElementById('profileTitle').value);
    formData.append('phone', document.getElementById('profilePhone').value);

    const photoInput = document.getElementById('profilePhotoInput');
    if (photoInput.files.length > 0) {
        formData.append('photo', photoInput.files[0]);
    }
    if (window._removePhoto) {
        formData.append('remove_photo', '1');
    }

    fetch('{{ route("profile.update") }}', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'Accept': 'application/json',
        },
        body: formData,
    })
    .then(async res => {
        const data = await res.json();
        if (!res.ok) {
            const errors = data.errors ? Object.values(data.errors).flat().join('<br>') : (data.message || 'Terjadi kesalahan.');
            throw new Error(errors);
        }
        return data;
    })
    .then(data => {
        msg.className = 'text-xs font-bold p-2.5 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200';
        msg.innerHTML = '<i class="fa-solid fa-check-circle mr-1"></i>' + data.message;
        msg.classList.remove('hidden');
        window._removePhoto = false;
        // Reload page to refresh all avatar instances
        setTimeout(() => location.reload(), 800);
    })
    .catch(err => {
        msg.className = 'text-xs font-bold p-2.5 rounded-xl bg-red-50 text-red-700 border border-red-200';
        msg.innerHTML = '<i class="fa-solid fa-circle-exclamation mr-1"></i>' + err.message;
        msg.classList.remove('hidden');
    })
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-floppy-disk text-xs"></i> Simpan Profil';
    });
}

const PROFILE_ORIGINAL_EMAIL = normalizeProfileEmail(@json(Auth::user()->email));
window._verifiedProfileEmail = null;
window._pendingProfileEmail = null;

function normalizeProfileEmail(value) {
    return String(value || '').trim().toLowerCase();
}

function setOtpMessage(message, tone = 'red') {
    const element = document.getElementById('emailChangeOtpMessage');
    element.className = `text-xs font-bold p-2.5 rounded-xl ${tone === 'green' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-red-50 text-red-700 border border-red-200'}`;
    element.innerHTML = '<i class="fa-solid fa-circle-exclamation mr-1"></i>' + message;
    element.classList.remove('hidden');
}

async function otpJsonResponse(response) {
    const data = await response.json();
    if (!response.ok) {
        const errors = data.errors ? Object.values(data.errors).flat().join('<br>') : (data.message || 'Terjadi kesalahan.');
        throw new Error(errors);
    }
    return data;
}

async function requestEmailChangeOtp(email) {
    const profileMessage = document.getElementById('profileFormMessage');
    const submitButton = document.getElementById('profileSubmitBtn');
    submitButton.disabled = true;
    profileMessage.classList.add('hidden');

    try {
        const formData = new FormData();
        formData.append('email', email);
        const response = await fetch('{{ route("profile.email-change-otp.send") }}', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken(), 'Accept': 'application/json' },
            body: formData,
        });
        const data = await otpJsonResponse(response);
        window._pendingProfileEmail = email;
        window._verifiedProfileEmail = null;
        document.getElementById('emailChangeOtp').value = '';
        document.getElementById('vpPhoneHint').textContent = data.phone_hint;
        document.getElementById('otpExpiryHint').textContent = `Berlaku sampai ${new Date(data.expires_at).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })}.`;
        document.getElementById('emailChangeOtpMessage').classList.add('hidden');
        openHeaderModal('emailChangeOtpModal');
        setTimeout(() => document.getElementById('emailChangeOtp').focus(), 150);
    } catch (error) {
        profileMessage.className = 'text-xs font-bold p-2.5 rounded-xl bg-red-50 text-red-700 border border-red-200';
        profileMessage.innerHTML = '<i class="fa-solid fa-circle-exclamation mr-1"></i>' + error.message;
        profileMessage.classList.remove('hidden');
    } finally {
        submitButton.disabled = false;
    }
}

async function verifyEmailChangeOtp(event) {
    event.preventDefault();
    const button = document.getElementById('verifyEmailChangeOtpBtn');
    button.disabled = true;
    try {
        const formData = new FormData();
        formData.append('otp', document.getElementById('emailChangeOtp').value.trim());
        const response = await fetch('{{ route("profile.email-change-otp.verify") }}', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken(), 'Accept': 'application/json' },
            body: formData,
        });
        const data = await otpJsonResponse(response);
        window._verifiedProfileEmail = window._pendingProfileEmail;
        setOtpMessage(data.message, 'green');
        setTimeout(() => {
            closeHeaderModal('emailChangeOtpModal');
            document.getElementById('editProfileForm').requestSubmit();
        }, 400);
    } catch (error) {
        setOtpMessage(error.message);
    } finally {
        button.disabled = false;
    }
}

// Photo preview handler
window._removePhoto = false;
document.getElementById('profilePhotoInput')?.addEventListener('change', function() {
    const file = this.files[0];
    if (!file) return;
    if (file.size > 2 * 1024 * 1024) {
        window.amsAlert('Ukuran foto maksimal 2 MB. Silakan pilih foto lain.', { title: 'Foto terlalu besar', tone: 'warning', okLabel: 'Mengerti' });
        this.value = '';
        return;
    }
    window._removePhoto = false;
    const reader = new FileReader();
    reader.onload = function(e) {
        const preview = document.getElementById('profileAvatarPreview');
        preview.innerHTML = '<img src="' + e.target.result + '" alt="Preview" class="w-full h-full object-cover">';
    };
    reader.readAsDataURL(file);
});

function markRemovePhoto() {
    window._removePhoto = true;
    const preview = document.getElementById('profileAvatarPreview');
    preview.innerHTML = '<span>{{ Auth::user()->initials ?? "?" }}</span>';
    document.getElementById('profilePhotoInput').value = '';
    const removeBtn = document.getElementById('removePhotoBtn');
    if (removeBtn) removeBtn.style.display = 'none';
}

document.getElementById('editProfileForm')?.addEventListener('submit', handleProfileSubmit);
document.getElementById('emailChangeOtpForm')?.addEventListener('submit', verifyEmailChangeOtp);
document.getElementById('resendEmailChangeOtpBtn')?.addEventListener('click', () => {
    if (window._pendingProfileEmail) requestEmailChangeOtp(window._pendingProfileEmail);
});
