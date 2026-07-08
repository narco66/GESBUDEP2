self.addEventListener('push', function (event) {
    let data = { title: 'GESBUDEP', body: 'Nouvelle notification' };
    try {
        if (event.data) {
            data = event.data.json();
        }
    } catch (e) {}

    event.waitUntil(
        self.registration.showNotification(data.title || 'GESBUDEP', {
            body: data.body || '',
            icon: '/favicon.ico',
            badge: '/favicon.ico',
            data: data,
        })
    );
});

self.addEventListener('notificationclick', function (event) {
    event.notification.close();
    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (clientList) {
            if (clientList.length > 0) {
                return clientList[0].focus();
            }
            return clients.openWindow('/dashboard');
        })
    );
});
