import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const escape = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

const box = document.getElementById('listing-map');
if (box) {
    const pins = JSON.parse(box.dataset.pins);
    const map = L.map(box, { scrollWheelZoom: false }).setView([23.2156, 77.4304], 12);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
    const markers = pins.map((p) => L.marker([p.lat, p.lng], {
        icon: L.divIcon({ className: '', iconSize: null, html: `<span class="absolute -translate-x-1/2 -translate-y-full rounded-full border-2 border-white bg-emerald-600 px-2.5 py-1 text-xs font-bold whitespace-nowrap text-white shadow-lg">${escape(p.price)}</span>` }),
        title: p.title,
    }).bindPopup(`<a href="${escape(p.url)}" class="block w-52"><img src="${escape(p.image)}" alt="" class="mb-2 h-28 w-full rounded-lg object-cover"><strong class="block text-sm text-slate-900">${escape(p.title)}</strong><span class="text-xs text-slate-600">${escape(p.place)}</span><strong class="mt-1 block text-sm text-emerald-700">${escape(p.price)}</strong></a>`).addTo(map));
    if (markers.length) map.fitBounds(L.featureGroup(markers).getBounds().pad(0.2), { maxZoom: 15 });
}
