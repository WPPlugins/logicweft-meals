# Bundled software and licences

LogicWeft Meals is GPL-2.0-or-later. Everything bundled with it is GPL-compatible and listed here and in readme.txt.

| Component | Where | Licence |
| --- | --- | --- |
| wc-ops-core (LogicWeft shared operations core) | vendor-prefixed/logicweft/wc-ops-core | GPL-2.0-or-later |
| wc-ops-core UI (shell, components, design tokens) | apps/wc-ops-core-ui (source, copied in at build), compiled into assets/ and apps/ui | GPL-2.0-or-later |
| Delivery zones, slots, the capacity guard, packing, routes and day close adapted from LogicWeft Dispatch; menu options and allergens from Plattivo (D-008) | src/Area, src/Slots, src/Selections, src/Deliveries, src/DayClose, src/Catalog | GPL-2.0-or-later (LogicWeft's own code, same licence as this plugin) |
| QR code encoder (from LogicWeft Salon; ISO/IEC 18004 byte mode) | src/Printing/Qr/QrCode.php, src/Printing/Qr/ReedSolomon.php | GPL-2.0-or-later (LogicWeft's own code, same licence as this plugin) |
| Workbox 7.4 (Operator App service worker) | assets/operator/sw.js | MIT (workbox-MIT.txt) |
| idb 7.1 by Jake Archibald (bundled by workbox-expiration) | assets/operator/sw.js | ISC (idb-ISC.txt) |
| React and React DOM | not bundled: the apps use the copy that ships with WordPress | MIT (react-MIT.txt, kept for the source in apps/) |
| Operator App icons (icon-192.png, icon-512.png) and the WordPress.org banner and icon | assets/operator; .wordpress-org (not in the zip) | GPL-2.0-or-later (made for this plugin) |

No fonts ship and none are loaded from elsewhere: the apps name their fonts first and fall back to the system fonts when the device does not have them. No sound files ship.

Add a row (and the licence text in this folder) for every library, font, sound or icon set added later, and the same line under "Third-party libraries" in readme.txt.
