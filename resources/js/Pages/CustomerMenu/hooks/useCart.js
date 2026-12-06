import { useCallback, useEffect, useMemo, useState } from 'react';

const CART_STORAGE_KEY = 'customer-menu-cart-v1';

function getCartStorageKey() {
    if (typeof window !== 'undefined' && window.__PF_STORE_SLUG) {
        return `${CART_STORAGE_KEY}:${window.__PF_STORE_SLUG}`;
    }
    return CART_STORAGE_KEY;
}

function readCartFromStorage() {
    if (typeof window === 'undefined') {
        return [];
    }

    try {
        const storedValue = window.localStorage.getItem(getCartStorageKey());

        if (!storedValue) {
            return [];
        }

        const parsed = JSON.parse(storedValue);
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

function toNumber(value) {
    const parsedValue = Number(value);
    return Number.isFinite(parsedValue) ? parsedValue : 0;
}

export function useCart() {
    const [items, setItems] = useState(readCartFromStorage);

    useEffect(() => {
        if (typeof window === 'undefined') {
            return;
        }

        const storageKey = getCartStorageKey();
        const currentStored = window.localStorage.getItem(storageKey);
        const nextStored = JSON.stringify(items);

        // Only update and emit if actual changes occurred to prevent infinite loops
        if (currentStored !== nextStored) {
            window.localStorage.setItem(storageKey, nextStored);
            window.dispatchEvent(new CustomEvent('local-cart-updated'));
        }
    }, [items]);

    useEffect(() => {
        if (typeof window === 'undefined') return;

        const syncWithStorage = () => {
            const stored = readCartFromStorage();
            setItems(current => {
                if (JSON.stringify(current) !== JSON.stringify(stored)) {
                    return stored;
                }
                return current;
            });
        };

        // Sync immediately on mount to catch Inertia cached state mismatches
        syncWithStorage();

        window.addEventListener('popstate', syncWithStorage);
        window.addEventListener('focus', syncWithStorage);
        window.addEventListener('local-cart-updated', syncWithStorage);

        return () => {
            window.removeEventListener('popstate', syncWithStorage);
            window.removeEventListener('focus', syncWithStorage);
            window.removeEventListener('local-cart-updated', syncWithStorage);
        };
    }, []);

    const getCartItemKey = (item) => {
        if (item.cartKey) return item.cartKey;
        const baseId = item.product_id ?? item.id;
        const obs = item.observation ? String(item.observation).trim() : '';
        return obs ? `${baseId}::${obs}` : String(baseId);
    };

    const addItem = useCallback((product, quantity = 1) => {
        const parsedQuantity = Math.max(1, Math.floor(toNumber(quantity)));

        setItems((currentItems) => {
            const productId = product.product_id ?? product.id;
            const isPizza = product.type === 'pizza';
            const normalizedObs = product.observation ? String(product.observation).trim() : null;
            const targetKey = isPizza
                ? (product.cartKey || `pizza::${product.id}::${Date.now()}::${Math.random().toString(36).slice(2, 6)}`)
                : (product.cartKey || (normalizedObs ? `${productId}::${normalizedObs}` : String(productId)));

            // Regular products merge strictly by product_id AND exact observation (variation)
            const existingItem = !isPizza
                ? currentItems.find((item) => getCartItemKey(item) === targetKey)
                : null;

            if (existingItem) {
                return currentItems.map((item) =>
                    getCartItemKey(item) === targetKey
                        ? { ...item, cartKey: targetKey, product_id: productId, quantity: item.quantity + parsedQuantity }
                        : item
                );
            }

            return [
                ...currentItems,
                {
                    ...product,
                    id: product.id,
                    product_id: productId,
                    cartKey: targetKey,
                    name: product.name,
                    price: toNumber(product.price),
                    imageUrl: product.image_url ?? product.imageUrl ?? null,
                    observation: normalizedObs,
                    quantity: parsedQuantity,
                },
            ];
        });
    }, []);

    const removeItem = useCallback((itemKeyOrId) => {
        setItems((currentItems) =>
            currentItems.filter((item) => getCartItemKey(item) !== itemKeyOrId && item.id !== itemKeyOrId)
        );
    }, []);

    const updateQuantity = useCallback((itemKeyOrId, nextQuantity) => {
        const parsedQuantity = Math.floor(toNumber(nextQuantity));

        setItems((currentItems) => {
            const matches = (item) => getCartItemKey(item) === itemKeyOrId || item.id === itemKeyOrId;

            if (parsedQuantity <= 0) {
                return currentItems.filter((item) => !matches(item));
            }

            return currentItems.map((item) =>
                matches(item) ? { ...item, quantity: parsedQuantity } : item
            );
        });
    }, []);

    const clearCart = useCallback(() => {
        setItems([]);
    }, []);

    const cartTotal = useMemo(() => {
        return items.reduce((total, item) => total + toNumber(item.price) * item.quantity, 0);
    }, [items]);

    const cartItemCount = useMemo(() => {
        return items.reduce((total, item) => total + item.quantity, 0);
    }, [items]);

    return {
        items,
        addItem,
        removeItem,
        updateQuantity,
        clearCart,
        cartTotal,
        cartItemCount,
    };
}
