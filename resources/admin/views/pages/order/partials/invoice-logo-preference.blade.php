<script>
    if (!window.$invoiceLogoPreference) {
        window.$invoiceLogoPreference = {
            storageKey: 'pos_invoice_print_show_logo',
            read() {
                try {
                    const saved = localStorage.getItem(this.storageKey);
                    if (saved === '0' || saved === 'false') return false;
                    if (saved === '1' || saved === 'true') return true;
                } catch (e) {}
                return true;
            },
            write(showLogo) {
                const value = Boolean(showLogo);
                try {
                    localStorage.setItem(this.storageKey, value ? '1' : '0');
                } catch (e) {}
                window.dispatchEvent(new CustomEvent('pos:invoice-logo-changed', {
                    detail: { showLogo: value }
                }));
                return value;
            },
            subscribe(component, onChange) {
                const cleanup = () => {
                    window.removeEventListener('pos:invoice-logo-changed', onCustom);
                    window.removeEventListener('storage', onStorage);
                };
                const onCustom = (event) => {
                    if (!component?.$root?.isConnected) {
                        cleanup();
                        return;
                    }
                    if (typeof event?.detail?.showLogo === 'boolean') {
                        onChange(event.detail.showLogo);
                    }
                };
                const onStorage = (event) => {
                    if (!component?.$root?.isConnected) {
                        cleanup();
                        return;
                    }
                    if (event?.key === this.storageKey) {
                        onChange(this.read());
                    }
                };
                window.addEventListener('pos:invoice-logo-changed', onCustom);
                window.addEventListener('storage', onStorage);
                return cleanup;
            }
        };
    }
</script>
