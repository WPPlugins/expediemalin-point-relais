=== Expédie Malin Point Relais ===
Contributors: expediemalin
Tags: pickup point, relay point, shipping, mondial relay, colissimo
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Customers choose their pickup point at checkout: Mondial Relay, Colissimo, Chronopost, UPS, Colis Privé. Orders arrive ready in Expédie Malin.

== Description ==

Expédie Malin Point Relais adds pickup point delivery to your WooCommerce checkout. Your customer picks a point on a list and a map, and the order arrives in [Expédie Malin](https://expediemalin.fr) with the point already selected: you only print the label.

This plugin requires an Expédie Malin account (French multi-carrier shipping service) with your WooCommerce store connected. The key that links the plugin to your account is created in Expédie Malin.

= Networks =

* Mondial Relay
* Colissimo pickup points
* Chronopost Chrono Relais and Shop2Shop
* UPS Access Point
* Colis Privé

Each network you enable becomes a WooCommerce shipping method, added to your shipping zones like any other method.

= For your customers =

* A “Choose a pickup point” button under the shipping method opens a list and an OpenStreetMap map of the nearest points, with distance and opening hours.
* Choosing a point is required to place the order, and the point must be in the delivery country.
* Logged-in customers find their last pickup point already selected.
* The chosen point is shown on the thank you page, in the order emails and in My Account.
* Once the label is created, the tracking number and link appear in the “order completed” email and in My Account.

Works with both the classic checkout and the block-based checkout.

= For you =

* For each method, choose a fixed price or the Expédie Malin real price based on the cart weight, with an adjustment in euros or as a percentage. If a product weight is missing, the fixed price applies.
* Free shipping from a cart amount.
* A network is hidden when the parcel exceeds its maximum weight. A packaging weight can be added.
* The order page shows the chosen point and a “Ship with Expédie Malin” button that opens the order directly in Expédie Malin.

== Installation ==

1. Install and activate the plugin (WooCommerce must be active).
2. In Expédie Malin, E-commerce orders page, click “Point relais” on your WooCommerce store, then create and copy the key.
3. In WordPress, WooCommerce > Settings > Expédie Malin tab: paste the key, choose your networks and save. The “Key verified” message confirms everything works.
4. In WooCommerce > Settings > Shipping, add the pickup point methods to your zones and set their price.

A step-by-step guide with screenshots (in French) is available at https://expediemalin.fr/guide-point-relais/

== Frequently Asked Questions ==

= Do I need an Expédie Malin account? =

Yes. The plugin searches pickup points and calculates real prices through your Expédie Malin account, and orders are shipped from Expédie Malin.

= Which countries are supported? =

Shipping from France. Pickup points are available in France and, depending on the network, in several European countries.

= Is my key visible to my customers? =

No. The key stays on your server: every call to Expédie Malin is made by WordPress, never by your customer’s browser.

= What happens if Expédie Malin does not respond? =

With the real price, the fixed price of the method applies. The pickup point search shows a clear message and the customer can try again.

== Screenshots ==

1. Pickup point choice at checkout: list and map.
2. The chosen point under the shipping method.
3. Price settings of a pickup point method: fixed or real price.
4. Plugin settings: key and networks.
5. Order page: chosen point, tracking and “Ship with Expédie Malin” button.

== External services ==

This plugin connects to the following services. Nothing is sent before the store owner enters an Expédie Malin key.

= Expédie Malin API (api.expediemalin.fr) =

Used to search pickup points and to calculate the real shipping price.

* Sent when a customer searches for pickup points at checkout: the network, postcode, city and country typed or entered at checkout, and the store key.
* Sent when WooCommerce calculates shipping with a real-price method: the enabled networks, the delivery postcode, city and country, the cart weight, and the store key.
* No customer name, email or full address is sent by the plugin.

Provided by Expédie Malin: [Terms of service](https://expediemalin.fr/cgv/), [Privacy policy](https://expediemalin.fr/confidentialite/).

= OpenStreetMap tiles (tile.openstreetmap.org) =

Map backgrounds are loaded by the customer’s browser when the pickup point window is opened, which shares the customer’s IP address with OpenStreetMap.

Provided by the OpenStreetMap Foundation: [Tile usage policy](https://operations.osmfoundation.org/policies/tiles/), [Privacy policy](https://osmfoundation.org/wiki/Privacy_Policy).

== Changelog ==

= 1.2.0 =
* Expédie Malin real price based on the parcel weight, with an adjustment in euros or as a percentage.
* Network hidden when the parcel is too heavy; adjustable packaging weight.
* Last pickup point remembered for logged-in customers.
* Parcel tracking in the “order completed” email and in My Account.
* “Ship with Expédie Malin” button on the order page.
* English source texts with French translation.

= 1.1.0 =
* Six networks: Mondial Relay, Colissimo, Chronopost Chrono Relais and Shop2Shop, UPS Access Point, Colis Privé.

== Upgrade Notice ==

= 1.2.0 =
Real price, tracking for your customers and “Ship with Expédie Malin” button.
