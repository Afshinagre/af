/**
 * service-worker.js
 * ------------------
 * IMPORTANT: This file must be placed at:
 *   /opt/lampp/htdocs/AfyaLink/service-worker.js
 * (project root, not in a subfolder)
 *
 * The browser registers this file and keeps it running in the background
 * so push notifications can be received even when AfyaLink isn't open.
 */

const CACHE_NAME = 'afyalink-v1';

// Called when the browser receives an incoming push notification
self.addEventListener('push', function(event) {
    let data = {};

    if (event.data) {
        try {
            data = event.data.json();
        } catch(e) {
            data = {
                title: 'AfyaLink Alert',
                body: event.data.text(),
            };
        }
    }

    const title   = data.title  || 'AfyaLink Health Alert';
    const options = {
        body:    data.body   || 'A new health alert has been posted.',
        icon:    data.icon   || '/AfyaLink/assets/icon-192.png',
        badge:   data.badge  || '/AfyaLink/assets/badge-72.png',
        data:    data.data   || { url: '/AfyaLink/citizen/view_content.php' },
        // Keep the notification visible until the user interacts with it
        requireInteraction: true,
        // Vibrate pattern for mobile: vibrate 200ms, pause 100ms, vibrate 200ms
        vibrate: [200, 100, 200],
    };

    event.waitUntil(
        self.registration.showNotification(title, options)
    );
});

// Called when the user clicks the notification popup
self.addEventListener('notificationclick', function(event) {
    event.notification.close();

    const targetUrl = event.notification.data?.url || '/AfyaLink/citizen/view_content.php';

    event.waitUntil(
        // Try to focus an already-open AfyaLink tab, otherwise open a new one
        clients.matchAll({ type: 'window', includeUncontrolled: true })
            .then(function(clientList) {
                for (const client of clientList) {
                    if (client.url.includes('/AfyaLink/') && 'focus' in client) {
                        return client.focus();
                    }
                }
                if (clients.openWindow) {
                    return clients.openWindow(targetUrl);
                }
            })
    );
});