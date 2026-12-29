import { attachVillageDropdown } from './village-dropdown';

export function registerCustomerLocation(Alpine) {
    Alpine.data('customerLocation', () => ({
        villageCode: '',
        villageSearch: '',
        villages: [],
        error: '',
        endpoint: '',
        requestId: 0,
        setVillageMenuOpen: null,
        outsideClickHandler: null,

        init() {
            const initialVillageCode = this.$el.dataset.villageCode || '';
            this.villageCode = initialVillageCode;
            this.endpoint = this.$el.dataset.endpoint || '';

            this.$nextTick(() => {
                if (!this.$el.isConnected) return;

                this.setVillageMenuOpen = attachVillageDropdown(this.$refs.villageInput, this.$refs.villageMenu);
                this.outsideClickHandler = (event) => {
                    if (this.$refs.villageInput?.contains(event.target) || this.$refs.villageMenu?.contains(event.target)) return;
                    this.closeVillageMenu();
                };
                document.addEventListener('click', this.outsideClickHandler);
            });

            if (this.villageCode) {
                this.loadSelectedVillage();
            }
        },

        destroy() {
            document.removeEventListener('click', this.outsideClickHandler);
            this.setVillageMenuOpen?.destroy?.();
        },

        async request(params) {
            const id = ++this.requestId;
            try {
                const url = new URL(this.endpoint, window.location.origin);
                Object.entries(params).forEach(([key, value]) => url.searchParams.set(key, value));
                const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const payload = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(payload.message || 'गाँव की सूची लोड नहीं हो सकी।');
                if (id !== this.requestId) return null;
                this.error = '';
                return payload;
            } catch (error) {
                if (id === this.requestId) this.error = error.message;
                return null;
            }
        },

        async loadSelectedVillage() {
            const payload = await this.request({ code: this.villageCode });
            if (payload?.selected) this.villageSearch = payload.selected.label;
        },

        onVillageInput() {
            this.villageCode = '';
            this.searchVillages();
        },

        async searchVillages() {
            const term = this.villageSearch.trim();
            this.villages = [];
            this.closeVillageMenu();
            if (term.length < 2) {
                this.requestId++;
                return;
            }
            const payload = await this.request({ q: term });
            if (!payload) return;

            this.villages = payload.data || [];
            this.$nextTick(() => this.setVillageMenuOpen?.(this.villages.length > 0));
        },

        selectVillage(item) {
            this.villageCode = item.code;
            this.villageSearch = item.label;
            this.villages = [];
            this.closeVillageMenu();
            this.error = '';
        },

        openVillageMenuIfReady() {
            if (this.villages.length) this.setVillageMenuOpen?.(true);
        },

        closeVillageMenu() {
            this.setVillageMenuOpen?.(false);
        },

        focusFirstVillageOption() {
            if (!this.villages.length) return;
            this.setVillageMenuOpen?.(true);
            this.$nextTick(() => this.$refs.villageMenu?.querySelector('[role="option"]')?.focus());
        },

        clearLocation() {
            this.villageCode = '';
            this.villageSearch = '';
            this.villages = [];
            this.requestId++;
            this.closeVillageMenu();
            this.error = '';
        },
    }));
}
