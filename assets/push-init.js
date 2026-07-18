/**
 * push-init.js
 * -------------
 * Include this script on every page (login, dashboard, citizen pages, admin pages)
 * so that any logged-in user who visits AfyaLink gets registered for push notifications.
 *
 * Place this file at: /opt/lampp/htdocs/AfyaLink/assets/push-init.js
 * Include in pages with: <script src="/AfyaLink/assets/push-init.js"></script>
 */

// YOUR AfyaLink VAPID public key (generated during setup)
const VAPID_PUBLIC_KEY = 'BMhCjD_Kp9rF9yIxUtT7m-2KZi658jwFQ0xNLTIoZOCtiIyAYKhnuBtwLRqOyp_lpwPQ0cGu_rdMd9SuYMjCgHc';

/**
 * Converts a VAPID public key (base64url string) to the Uint8Array format
 * the browser's pushManager.subscribe() requires.
 */
function urlBase64ToUint8Array(base64String) {
    const padding  = '='.repeat((4 - base64String.length % 4) % 4);
    const base64   = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const rawData  = window.atob(base64);
    const output   = new Uint8Array(rawData.length);
    for (let i = 0; i < rawData.length; ++i) {
        output[i] = rawData.charCodeAt(i);
    }
    return output;
}

/**
 * Sends the browser's push subscription object to your PHP backend
 * (subscribe.php) so it gets stored in push_subscriptions table.
 */
async function saveSubscription(subscription) {
    const response = await fetch('/AfyaLink/notifications/subscribe.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(subscription),
    });
    return response.json();
}

/**
 * Main init function — registers the service worker, then subscribes
 * the user to push (or verifies they're already subscribed).
 * Called automatically when this script loads.
 */
async function initPushNotifications() {
    // Browser support check — older browsers or HTTP (non-localhost) won't have these
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
        console.log('AfyaLink: Push notifications not supported in this browser.');
        return;
    }

    try {
        // Register the service worker
        const registration = await navigator.serviceWorker.register(
            '/AfyaLink/service-worker.js'
        );

        // Check if already subscribed
        let subscription = await registration.pushManager.getSubscription();

        if (!subscription) {
            // Not yet subscribed — request permission and subscribe
            const permission = await Notification.requestPermission();

            if (permission !== 'granted') {
                console.log('AfyaLink: Push permission denied by user.');
                return;
            }

            subscription = await registration.pushManager.subscribe({
                userVisibleOnly:      true,
                applicationServerKey: urlBase64ToUint8Array(VAPID_PUBLIC_KEY),
            });

            // Save the new subscription to your database
            const result = await saveSubscription(subscription);
            if (result.success) {
                console.log('AfyaLink: Push notifications enabled successfully.');
            }
        }
        // If already subscribed, nothing to do — subscription is still valid
    } catch (error) {
        console.error('AfyaLink: Push notification setup failed:', error);
    }
}

// Run when the page finishes loading
window.addEventListener('load', initPushNotifications);