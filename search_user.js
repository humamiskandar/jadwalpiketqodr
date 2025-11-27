// Search Users Component - Updated for Sticky Nav Compatibility in Jadwal Imam
class SearchUsers {
    constructor(options = {}) {
        this.searchInputId = options.searchInputId || 'searchInput';
        this.dropdownId = options.dropdownId || 'userDropdown';
        this.filterStatusId = options.filterStatusId || 'filter-status';
        this.highlightClass = options.highlightClass || 'highlight-user';
        this.dataAttribute = options.dataAttribute || 'data-user-id';
        this.currentFocus = -1;
        this.dropdown = null; // Store dropdown element reference
        this.searchInput = null; // Store search input element reference
        this.originalParent = null; // Store original parent of dropdown
        this.scrollHandler = this.onScroll.bind(this); // Bind scroll handler
        this.resizeHandler = this.onResize.bind(this); // Bind resize handler
        this.init();
    }

    init() {
        this.searchInput = document.getElementById(this.searchInputId);
        this.dropdown = document.getElementById(this.dropdownId);

        if (!this.searchInput || !this.dropdown) {
            console.error("Search input or dropdown not found!");
            return;
        }

        // Store the original parent of the dropdown
        this.originalParent = this.dropdown.parentNode;

        // Input event untuk filter
        this.searchInput.addEventListener('input', (e) => {
            this.filterUsers(e.target.value);
            this.currentFocus = -1;
        });

        // Focus event untuk show dropdown
        this.searchInput.addEventListener('focus', () => {
            if (this.searchInput.value.length > 0) {
                this.showDropdown();
            }
        });

        // Blur event (optional, can be used to hide on losing focus)
        this.searchInput.addEventListener('blur', (e) => {
            // Delay hiding to allow click on dropdown item
            setTimeout(() => {
                if (!e.relatedTarget || !e.relatedTarget.closest('#' + this.dropdownId)) {
                    this.hideDropdown();
                }
            }, 150);
        });

        // Keyboard navigation
        this.searchInput.addEventListener('keydown', (e) => {
            const items = this.getVisibleItems();
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                this.currentFocus++;
                this.setActiveItem(items);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                this.currentFocus--;
                this.setActiveItem(items);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (this.currentFocus > -1 && items[this.currentFocus]) {
                    items[this.currentFocus].click();
                } else if (this.currentFocus === -1 && items.length > 0) {
                    // If no item is focused but list is open, focus the first item
                    this.currentFocus = 0;
                    this.setActiveItem(items);
                    items[this.currentFocus].click();
                }
            } else if (e.key === 'Escape') {
                this.hideDropdown();
                this.currentFocus = -1;
            }
        });

        // Click outside untuk close dropdown
        document.addEventListener('click', (e) => {
            if (!e.target.closest('.search-input-wrapper') && !e.target.closest('#' + this.dropdownId)) {
                this.hideDropdown();
            }
        });

        // Click pada dropdown item
        this.dropdown.addEventListener('click', (e) => {
            const option = e.target.closest('.user-option');
            if (option) {
                const userId = option.dataset.userId;
                const userName = option.dataset.userName;
                this.selectUser(userId, userName);
            }
        });
    }

    getVisibleItems() {
        if (!this.dropdown) return [];
        return Array.from(this.dropdown.querySelectorAll('.user-option:not(.hidden-item)'));
    }

    setActiveItem(items) {
        this.removeActiveState();
        if (!items.length) return;
        if (this.currentFocus >= items.length) this.currentFocus = 0;
        if (this.currentFocus < 0) this.currentFocus = items.length - 1;
        const activeItem = items[this.currentFocus];
        if (activeItem) {
            activeItem.classList.add('active');
            // Scroll item aktif ke dalam tampilan
            activeItem.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }
    }

    removeActiveState() {
        if (this.dropdown) {
            this.dropdown.querySelectorAll('.user-option').forEach(item => item.classList.remove('active'));
        }
    }

    showDropdown() {
        if (!this.dropdown || !this.searchInput) return;

        // Calculate position relative to viewport
        const inputRect = this.searchInput.getBoundingClientRect();
        const scrollTop = window.pageYOffset || document.documentElement.scrollTop;

        // Remove from original parent and append to body for absolute positioning
        if (this.dropdown.parentNode !== document.body) {
            this.originalParent = this.dropdown.parentNode; // Ensure originalParent is set
            document.body.appendChild(this.dropdown);
        }

        // Apply absolute positioning
        this.dropdown.style.position = 'absolute';
        this.dropdown.style.top = `${inputRect.bottom + scrollTop}px`; // Position below input
        this.dropdown.style.left = `${inputRect.left + window.pageXOffset}px`; // Align with input's left
        this.dropdown.style.width = `${inputRect.width}px`; // Match input width
        // --- PERUBAHAN: Gunakan z-index rendah untuk tetap di bawah navbar sticky ---
        // Navbar memiliki z-index: 999, sub navbar z-[998], card z-[50].
        // Kita atur z-index dropdown agar tetap berada di bawah navbar sticky.
        this.dropdown.style.zIndex = '45'; // Nilai lebih rendah dari navbar (999)

        this.dropdown.classList.add('show');

        // Add scroll and resize listeners
        window.addEventListener('scroll', this.scrollHandler, true); // Use capture phase
        window.addEventListener('resize', this.resizeHandler);
    }

    hideDropdown() {
        if (!this.dropdown) return;

        this.dropdown.classList.remove('show');
        this.removeActiveState();

        // Remove scroll and resize listeners
        window.removeEventListener('scroll', this.scrollHandler, true);
        window.removeEventListener('resize', this.resizeHandler);

        // Move dropdown back to its original parent if it was moved to body
        if (this.dropdown.parentNode === document.body && this.originalParent) {
            this.originalParent.appendChild(this.dropdown);
        }

        // Reset positioning styles
        this.dropdown.style.position = '';
        this.dropdown.style.top = '';
        this.dropdown.style.left = '';
        this.dropdown.style.width = '';
        this.dropdown.style.zIndex = '';
    }

    // Scroll handler to hide dropdown if scrolling outside
    onScroll(e) {
        if (!e.target.closest('.search-input-wrapper') && !e.target.closest('#' + this.dropdownId)) {
            this.hideDropdown();
        }
    }

    // Resize handler to hide dropdown on window resize
    onResize() {
        this.hideDropdown();
    }

    filterUsers(query) {
        if (!this.dropdown) return;

        const items = this.dropdown.querySelectorAll('.user-option');
        const headers = this.dropdown.querySelectorAll('.dropdown-header'); // Jika ada header
        const lowerQuery = query.toLowerCase().trim();

        if (lowerQuery.length === 0) {
            this.hideDropdown();
            return;
        }

        let pengurusVisible = false; // Jika ada filter kategori
        let santriVisible = false;   // Jika ada filter kategori

        items.forEach(item => {
            const name = item.dataset.userName.toLowerCase();

            if (name.includes(lowerQuery)) {
                item.classList.remove('hidden-item');

                // Jika ada header kategori, perbarui visibilitas
                let currentElement = item.previousElementSibling;
                while (currentElement) {
                    if (currentElement.classList.contains('dropdown-header')) {
                        if (currentElement.textContent.includes('Pengurus')) {
                            pengurusVisible = true;
                        } else if (currentElement.textContent.includes('Santri')) {
                            santriVisible = true;
                        }
                        break;
                    }
                    currentElement = currentElement.previousElementSibling;
                }
            } else {
                item.classList.add('hidden-item');
            }
        });

        // Show/hide headers based on visibility (jika ada filter kategori)
        if (headers) {
            headers.forEach(header => {
                if (header.textContent.includes('Pengurus')) {
                    header.style.display = pengurusVisible ? 'block' : 'none';
                } else if (header.textContent.includes('Santri')) {
                    header.style.display = santriVisible ? 'block' : 'none';
                }
            });
        }

        this.showDropdown(); // Re-position after filtering
    }

    selectUser(userId, userName) {
        if (!this.searchInput) return;
        // Set input value
        this.searchInput.value = userName;
        this.hideDropdown(); // Hide dropdown after selection

        // Highlight user
        this.highlightUser(userId, userName);
    }

    highlightUser(userId, userName) {
        if (!this.dataAttribute) return;

        // Remove previous highlights
        document.querySelectorAll(`.${this.highlightClass}`).forEach(el => {
            el.classList.remove(this.highlightClass);
        });

        // Add highlights to matching user
        document.querySelectorAll(`[${this.dataAttribute}="${userId}"]`).forEach(el => {
            // Jangan highlight dropdown items atau headers
            if (!el.classList.contains('user-option') && !el.classList.contains('dropdown-header')) {
                el.classList.add(this.highlightClass);
            }
        });

        // Update status
        const statusEl = document.getElementById(this.filterStatusId);
        if (statusEl) {
            statusEl.textContent = `✓ Menampilkan jadwal untuk: ${userName}`;
        }

        // Scroll to first highlight
        const firstHighlight = document.querySelector(`.${this.highlightClass}`);
        if (firstHighlight) {
            setTimeout(() => {
                firstHighlight.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }, 100);
        }
    }

    clearHighlight() {
        if (!this.searchInput || !this.dropdown) return;

        this.searchInput.value = '';

        // Remove highlights
        document.querySelectorAll(`.${this.highlightClass}`).forEach(el => {
            el.classList.remove(this.highlightClass);
        });

        // Reset dropdown
        this.dropdown.querySelectorAll('.user-option').forEach(item => {
            item.classList.remove('hidden-item');
        });
        this.dropdown.querySelectorAll('.dropdown-header').forEach(header => {
            header.style.display = 'block';
        });

        // Clear status
        const statusEl = document.getElementById(this.filterStatusId);
        if (statusEl) {
            statusEl.textContent = '';
        }

        this.hideDropdown();
        this.currentFocus = -1;
    }
}

// Initialize dengan opsi default
document.addEventListener('DOMContentLoaded', () => {
    const searchUsers = new SearchUsers({
        searchInputId: 'searchInput',
        dropdownId: 'userDropdown',
        filterStatusId: 'filter-status',
        highlightClass: 'highlight-user',
        dataAttribute: 'data-user-id'
    });

    // Fungsi global untuk clear (jika diperlukan)
    window.clearSearchAndHighlight = function() {
        searchUsers.clearHighlight();
    };
});