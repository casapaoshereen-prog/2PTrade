/*
 * 2PTrade shared language switcher.
 *
 * Keeps one preference in localStorage (and a cookie for cache/offline
 * shells), translates the DOM in place, and works without a network request.
 * Translated nodes remember their original English text so switching back is
 * immediate and does not need a reload.
 */
(function () {
    'use strict';

    var STORAGE_KEY = 'pt_language';
    var COOKIE_NAME = 'pt_language';
    var EVENT_NAME = 'pt:languagechange';
    var ATTRS = ['placeholder', 'title', 'aria-label', 'alt'];
    var current = 'en';

    // English (source) -> Filipino. Brand names and technical tokens are
    // intentionally left as-is.
    var PHRASES = {
        "2P Trade Owner Dashboard": "Talablero ng May-ari ng 2P Trade",
        "2P Trade - Owner Dashboard": "2P Trade - Talablero ng May-ari",
        "2P Trade - Inventory Stock & Pricing": "2P Trade - Imbentaryo at Presyo",
        "2P Trade - Orders & Sales": "2P Trade - Mga Order at Benta",
        "2PTrade Owner Management System": "Sistema ng Pamamahala ng May-ari ng 2PTrade",
        "2PTrade - Customer Home": "2PTrade - Tahanan ng Kliyente",
        "2PTrade - Chicken Products": "2PTrade - Mga Produkto ng Manok",
        "2PTrade - Pork Products": "2PTrade - Mga Produkto ng Baboy",
        "2PTrade - Order Confirmation": "2PTrade - Pagkumpirma ng Order",
        "2PTrade - Notice": "2PTrade - Paalala",
        "Checkout - 2PTrade": "Pag-checkout - 2PTrade",
        "Customer Messages - 2PTrade": "Mga Mensahe ng Kliyente - 2PTrade",
        "Messages - 2PTrade": "Mga Mensahe - 2PTrade",
        "Pig Purchase - 2PTrade": "Pagbili ng Baboy - 2PTrade",
        "Product Details - 2PTrade": "Mga Detalye ng Produkto - 2PTrade",
        "Chicken Production - 2P Trade": "Paggawa ng Manok - 2P Trade",
        "Reports & Analytics - 2PTrade": "Mga Ulat at Pagsusuri - 2PTrade",
        "Log In | 2PTrade": "Mag-log In | 2PTrade",
        "Sign Up | 2PTrade": "Mag-sign Up | 2PTrade",
        "Offline Login | 2PTrade": "Offline Login | 2PTrade",
        "Offline | 2PTrade": "Offline | 2PTrade",

        "Customer Panel": "Panel ng Kliyente",
        "Owner Panel": "Panel ng May-ari",
        "Owner": "May-ari",
        "Customer": "Kliyente",
        "Dashboard": "Dashboard",
        "Home": "Tahanan",
        "Customer Home": "Tahanan ng Kliyente",
        "Chicken Products": "Mga Produkto ng Manok",
        "Pork Products": "Mga Produkto ng Baboy",
        "View Chicken Products": "Tingnan ang Mga Produkto ng Manok",
        "View Pork Products": "Tingnan ang Mga Produkto ng Baboy",
        "Chicken": "Manok",
        "Pork": "Baboy",
        "Meat/Cut": "Karne/Hiwa",
        "Add Meat/Cut": "Magdagdag ng Karne/Hiwa",
        "Edit Meat/Cut": "I-edit ang Karne/Hiwa",
        "Inventory": "Imbentaryo",
        "Inventory Management": "Pamamahala ng Imbentaryo",
        "Inventory Stock & Pricing": "Imbentaryo at Presyo",
        "Orders & Sales": "Mga Order at Benta",
        "Order Management": "Pamamahala ng Order",
        "Order List": "Listahan ng Order",
        "Reports": "Mga Ulat",
        "Reports & Analytics": "Mga Ulat at Pagsusuri",
        "Messages": "Mga Mensahe",
        "Log out": "Mag-log out",
        "Back": "Bumalik",
        "Back to Home": "Bumalik sa Tahanan",
        "Back to Products": "Bumalik sa Mga Produkto",
        "View All Orders": "Tingnan Lahat ng Order",
        "Shop by Category": "Pumili ayon sa Kategorya",
        "Choose a category to browse available products.": "Pumili ng kategorya para makita ang mga available na produkto.",
        "Select Category": "Pumili ng Kategorya",
        "Category": "Kategorya",

        "Buy Now": "Bumili Ngayon",
        "Order This Product": "I-order ang Produktong Ito",
        "Place Order": "Mag-order",
        "Checkout": "Pag-checkout",
        "Continue Shopping": "Magpatuloy sa Pamimili",
        "Add": "Idagdag",
        "Edit": "I-edit",
        "Delete": "Tanggalin",
        "Update": "I-update",
        "Save": "I-save",
        "Save Stock/Price": "I-save ang Stock/Presyo",
        "Cancel": "Kanselahin",
        "Clear": "I-clear",
        "Search": "Maghanap",
        "Send": "Ipadala",
        "Send Message": "Magpadala ng Mensahe",
        "Send a Message": "Magpadala ng Mensahe",
        "Message Owner": "Mensahi ang May-ari",
        "Reply": "Sumagot",
        "Copy": "Kopyahin",
        "Max": "Pinakamarami",
        "Filter": "I-filter",
        "Date Filter": "Filter ng Petsa",
        "Daily": "Araw-araw",
        "Weekly": "Lingguhan",
        "Monthly": "Buwanan",
        "Yearly": "Taunan",
        "Custom": "Pasadya",

        "Customer Information": "Impormasyon ng Kliyente",
        "Full Name": "Buong Pangalan",
        "Delivery Address": "Tirahan ng Paghahatid",
        "Contact Number": "Numero ng Kontak",
        "Payment Method": "Paraan ng Pagbabayad",
        "Payment": "Pagbabayad",
        "Cash on Delivery": "Bayad sa Paghahatid",
        "GCash Payment Screenshot": "Screenshot ng Pagbabayad sa GCash",
        "GCash payment screenshot": "Screenshot ng pagbabayad sa GCash",
        "GCash Payment Status": "Status ng Pagbabayad sa GCash",
        "Amount to Pay": "Halagang Babayaran",
        "Total to Pay": "Kabuuang Babayaran",
        "Pay the exact amount": "Bayaran ang eksaktong halaga",
        "Open GCash, tap": "Buksan ang GCash, i-tap",
        ", then pay to this account:": ", pagkatapos bayaran ang account na ito:",
        "Scan the GCash QR code": "I-scan ang QR code ng GCash",
        "Screenshot your GCash receipt after paying.": "Kumuha ng screenshot ng resibo ng GCash pagkatapos magbayad.",
        "Upload your receipt": "I-upload ang iyong resibo",
        "JPG, PNG, or WEBP only. Maximum file size: 5 MB.": "JPG, PNG, o WEBP lang. Pinakamataas na laki: 5 MB.",
        "Your GCash payment proof is awaiting verification": "Ang patunay ng iyong pagbabayad sa GCash ay hinihintay ang beripikasyon",
        "Your payment has been verified. Thank you!": "Na-verify na ang iyong pagbabayad. Salamat!",
        "Your payment proof was rejected.": "Tinanggihan ang iyong patunay ng pagbabayad.",
        "Your payment will remain pending until the owner verifies": "Mananatiling nakabinbay ang iyong pagbabayad hangga't hindi pa ito bine-verify ng may-ari",
        "the transaction.": "ang transaksyon.",
        "Please review your information before placing your order.": "Paki-review ang iyong impormasyon bago mag-order.",
        "Review your order and provide your delivery information.": "Suriin ang iyong order at ibigay ang impormasyon sa paghahatid.",
        "Pay in cash when your order arrives.": "Magbayad ng cash pagdating ng iyong order.",
        "Pay now using the QR code below.": "Magbayad ngayon gamit ang QR code sa ibaba.",

        "Order Details": "Mga Detalye ng Order",
        "Order Summary": "Buod ng Order",
        "Order Status": "Status ng Order",
        "Order ID": "ID ng Order",
        "Order Date": "Petsa ng Order",
        "Date Ordered": "Petsa ng Pag-order",
        "Order Successfully Placed!": "Matagumpay na Naipalagay ang Order!",
        "Order Confirmation": "Pagkumpirma ng Order",
        "Review the details of your order.": "Suriin ang mga detalye ng iyong order.",
        "Thank you for ordering from 2PTrade.": "Salamat sa pag-order mula sa 2PTrade.",
        "Items Subtotal": "Subtotal ng Mga Item",
        "Delivery Fee": "Bayad sa Paghahatid",
        "Total Amount": "Kabuuang Halaga",
        "Subtotal": "Subtotal",
        "Status": "Status",
        "Status:": "Status:",
        "Reason:": "Dahilan:",
        "Proof": "Patunay",
        "No proof": "Walang patunay",
        "Pending": "Nakabinbay",
        "Confirmed": "Kumpirmado",
        "Processing": "Pinoproseso",
        "Ready": "Handa",
        "Delivered": "Naihatid",
        "Completed": "Tapos",
        "Cancelled": "Kanselado",
        "Available": "May Stock",
        "Unavailable": "Hindi Available",
        "Products Unavailable": "Walang Available na Produkto",
        "Customer Orders": "Mga Order ng Kliyente",
        "Customer Name": "Pangalan ng Kliyente",
        "Cancelled Orders": "Mga Kanseladong Order",
        "Completed Orders": "Mga Tapos na Order",
        "Recent Transactions": "Mga Kamakailang Transaksyon",
        "Latest delivered customer orders": "Mga pinakabagong naihatid na order ng kliyente",
        "No delivered transactions found.": "Walang naihatid na transaksyon na natagpuan.",
        "No orders found": "Walang natagpuang order",
        "Customer orders will appear here.": "Dito lalabas ang mga order ng kliyente.",
        "Search Orders": "Maghanap ng Order",
        "Search using order ID, customer name, or status.": "Maghanap gamit ang ID ng order, pangalan ng kliyente, o status.",

        "Product Details": "Mga Detalye ng Produkto",
        "Product Name / Meat Cut": "Pangalan ng Produkto / Hiwa ng Karne",
        "Price": "Presyo",
        "Price (₱)": "Presyo (₱)",
        "Current Stock": "Kasulong na Stock",
        "Available Stock": "Available na Stock",
        "Stock": "Stock",
        "Quantity:": "Dami:",
        "Unit": "Yunit",
        "Kilogram (kg)": "Kilogramo (kg)",
        "Piece": "Piraso",
        "Quantity (Sack)": "Dami (Sako)",
        "Quantity (sack)": "Dami (sako)",
        "Quantity (kg)": "Dami (kg)",
        "Quantity ( )": "Dami ()",
        "Description": "Paglalarawan",
        "Estimated total": "Tinatayang kabuuan",
        "Maximum available stock:": "Pinakamataas na available na stock:",
        "Choose your quantity, then continue to checkout.": "Piliin ang dami, pagkatapos magpatuloy sa pag-checkout.",
        "Review the product information and choose your quantity.": "Suriin ang impormasyon ng produkto at piliin ang dami.",
        "Browse available chicken products and cuts.": "Tingnan ang mga available na produkto at hiwa ng manok.",
        "Browse available pork products and cuts.": "Tingnan ang mga available na produkto at hiwa ng baboy.",
        "Browse our available pork products and view their details before placing an order.": "Tingnan ang mga available na produkto ng baboy at ang mga detalye nito bago mag-order.",
        "Available Pork Products": "Mga Available na Produkto ng Baboy",
        "No Chicken Products Available": "Walang Available na Produkto ng Manok",
        "No Pork Products Available": "Walang Available na Produkto ng Baboy",
        "There are currently no available chicken products. Please check again later.": "Sa kasalukuyan ay walang available na produkto ng manok. Pakisuri muli mamaya.",
        "There are currently no available pork products. Please check again later.": "Sa kasalukuyan ay walang available na produkto ng baboy. Pakisuri muli mamaya.",
        "No products found": "Walang natagpuang produkto",
        "No items found": "Walang natagpuang item",
        "Your cart items are no longer available. Please return to shopping and choose a product.": "Ang mga item sa iyong kart ay hindi na available. Pakibumalik sa pamimili at pumili ng produkto.",
        "Add a product or change your search.": "Magdagdag ng produkto o baguhin ang iyong paghahanap.",
        "View Product": "Tingnan ang Produkto",
        "Enter the product details below.": "Ilagay ang mga detalye ng produkto sa ibaba.",

        "Chicken Records": "Mga Talaan ng Manok",
        "Chicken Record": "Talaan ng Manok",
        "Chicken Batch": "Batch ng Manok",
        "Chicken Batch Records": "Mga Talaan ng Batch ng Manok",
        "Batch ID": "ID ng Batch",
        "Batch ID:": "ID ng Batch:",
        "Age (Days)": "Edad (Araw)",
        "Age (days):": "Edad (araw):",
        "Heads": "Bilang ng Ulo",
        "No. of heads:": "Bilang ng ulo:",
        "Total Chicken Heads": "Kabuuang Bilang ng Ulo ng Manok",
        "Total Chickens": "Kabuuang Manok",
        "Save Chicken Record": "I-save ang Talaan ng Manok",
        "No chicken batch records yet.": "Wala pang talaan ng batch ng manok.",
        "Chicken mortality is recorded through Chicken Records and displayed": "Ang pagkamatay ng manok ay naitala sa pamamagitan ng Mga Talaan ng Manok at ipinapakita",
        "above per batch. Actual spoiled meat product quantity and spoilage": "sa itaas bawat batch. Ang aktwal na dami ng sirang karne at pagkasira",
        "losses are not yet recorded separately in the system.": "ay hindi pa naitatala nang hiwalay sa sistema.",
        "Chicken Mortality Records per Batch": "Mga Talaan ng Pagkamatay ng Manok bawat Batch",
        "No chicken mortality records found for the selected date range.": "Walang natagpuang talaan ng pagkamatay ng manok para sa napiling hanay ng petsa.",
        "Number of Losses": "Bilang ng Pagkawala",
        "Losses/Mortality:": "Pagkawala/Pagkamatay:",
        "Total Chicken Mortality": "Kabuuang Pagkamatay ng Manok",
        "Feed Consumption": "Pagkonsumo ng Pagkain",
        "Feed Consumption Records": "Mga Talaan ng Pagkonsumo ng Pagkain",
        "Feed Type": "Uri ng Pagkain",
        "Feed type": "Uri ng pagkain",
        "Save Feed Consumption": "I-save ang Pagkonsumo ng Pagkain",
        "No feed consumption records yet.": "Wala pang talaan ng pagkonsumo ng pagkain.",
        "Save a chicken batch first before recording feed consumption.": "Mag-save muna ng batch ng manok bago itala ang pagkonsumo ng pagkain.",
        "Select Chicken Batch": "Pumili ng Batch ng Manok",
        "From recorded batch(es)": "Mula sa mga naunang batch",
        "From:": "Mula:",
        "Pig Purchase": "Pagbili ng Baboy",
        "Pig Purchase Records": "Mga Talaan ng Pagbili ng Baboy",
        "Record Pig Purchase": "Itala ang Pagbili ng Baboy",
        "Record and manage pig purchases from suppliers.": "Itala at pamahalaan ang pagbili ng baboy mula sa mga supplier.",
        "View previously recorded purchases.": "Tingnan ang mga dating naitatalang pagbili.",
        "Saved purchases will appear here.": "Dito lalabas ang mga nai-save na pagbili.",
        "No pig purchase records yet.": "Wala pang talaan ng pagbili ng baboy.",
        "Enter the supplier and purchase details below.": "Ilagay ang mga detalye ng supplier at pagbili sa ibaba.",
        "Supplier / Seller": "Supplier / Nagbebenta",
        "Supplier / Seller Name": "Pangalan ng Supplier / Nagbebenta",
        "Number of Pigs": "Bilang ng Baboy",
        "No. of Pigs": "Bilang ng baboy",
        "Total Pigs": "Kabuuang Baboy",
        "Total Weight (kg)": "Kabuuang Timbang (kg)",
        "Weight (kg)": "Timbang (kg)",
        "Weight (kg):": "Timbang (kg):",
        "Total Cost": "Kabuuang Gastos",
        "Total cost (₱)": "Kabuuang gastos (₱)",
        "Total Purchase Cost (₱)": "Kabuuang Gastos sa Pagbili (₱)",
        "Purchase Date": "Petsa ng Pagbili",
        "Save Purchase Record": "I-save ang Talaan ng Pagbili",
        "Trusted Supplier": "Pinagkakatiwalaang Supplier",
        "Product Inventory Summary": "Buod ng Imbentaryo ng Produkto",
        "Total Products": "Kabuuang Produkto",
        "Total Current Stock": "Kabuuang Kasulong Stock",
        "Number of Products": "Bilang ng Produkto",
        "Total products:": "Kabuuang produkto:",
        "Summary Cards": "Mga Buod na Kard",
        "View and update product quantities and prices.": "Tingnan at i-update ang dami at presyo ng produkto.",
        "Select a product row first before editing or deleting.": "Pumili muna ng produkto bago i-edit o tanggalin.",

        "Sales Summary Report": "Buod ng Ulat sa Benta",
        "Daily Sales Records": "Araw-araw na Talaan ng Benta",
        "Inventory & Spoilage Report": "Ulat sa Imbentaryo at Pagkasira",
        "Spoilage Information:": "Impormasyon sa Pagkasira:",
        "Losses": "Pagkawala",
        "Net Profit": "Netong Kita",
        "Total Sales": "Kabuuang Benta",
        "Total Orders": "Kabuuang Order",
        "Total Orders:": "Kabuuang Order:",
        "Date": "Petsa",
        "Date Recorded": "Petsa ng Pag-record",
        "No sales records found for the selected date range.": "Walang natagpuang talaan ng benta para sa napiling hanay ng petsa.",
        "No inventory records available.": "Walang available na talaan ng imbentaryo.",
        "Overview of sales, purchases, expenses, inventory, and chicken mortality.": "Pangkalahatang-ideya ng benta, pagbili, gastos, imbentaryo, at pagkamatay ng manok.",
        "Quality products and convenient ordering for our customers.": "De-kalidad na produkto at maginhawang pag-order para sa aming mga kliyente.",
        "Why Choose Us?": "Bakit Kami ang Pipiliin?",
        "Affordable Price": "Abot-kamay na Presyo",
        "Fresh & Quality": "Sariwa at De-kalidad",

        "Conversations": "Mga Pag-uusap",
        "Customer conversation": "Pag-uusap ng kliyente",
        "Customer messages in one place": "Mga mensahe ng kliyente sa iisang lugar",
        "Review customer conversations and reply from one place.": "Suriin ang mga pag-uusap ng kliyente at sumagot sa iisang lugar.",
        "Select a customer from the list to view and reply to their messages.": "Pumili ng kliyente sa listahan para tingnan at sagutin ang mga mensahe nito.",
        "Message History": "Kasaysayan ng Mensahe",
        "Your Messages": "Iyong Mga Mensahe",
        "Your Message": "Iyong Mensahe",
        "To:": "Para kay:",
        "You ·": "Ikaw ·",
        "You:": "Ikaw:",
        "No conversations yet": "Wala pang pag-uusap",
        "No messages yet": "Wala pang mensahe",
        "No messages in this conversation.": "Walang mensahe sa pag-uusap na ito.",
        "Customer messages will appear here.": "Dito lalabas ang mga mensahe ng kliyente.",
        "Your messages will appear here.": "Dito lalabas ang iyong mga mensahe.",
        "Replies are limited to 5000 characters.": "Ang mga sagot ay limitado sa 5000 character.",
        "Reply below to start the conversation.": "Sumagot sa ibaba para simulan ang pag-uusap.",
        "Send a message to the owner and view your message history.": "Magpadala ng mensahe sa may-ari at tingnan ang kasaysayan ng iyong mga mensahe.",

        "Welcome,": "Maligayang pagdating,",
        "Log In": "Mag-log In",
        "Sign in to your account": "Mag-sign in sa iyong account",
        "Username": "Username",
        "Password": "Password",
        "Enter your username": "Ilagay ang iyong username",
        "Enter your password": "Ilagay ang iyong password",
        "Enter your full name": "Ilagay ang iyong buong pangalan",
        "Confirm Password": "Kumpirmahin ang Password",
        "Show password": "Ipakita ang password",
        "Show passwords": "Ipakita ang mga password",
        "Sign Up": "Mag-sign Up",
        "Create your Customer account": "Gumawa ng iyong account bilang Kliyente",
        "Already have an account?": "May account ka na?",
        "Don't have an account?": "Wala ka pang account?",
        "Offline login": "Offline login",
        "Use your existing account username and password. Offline access is local verification only.": "Gamitin ang iyong kasalukuyang username at password. Ang offline access ay lokal na beripikasyon lamang.",
        "Log In Offline": "Mag-log In Offline",
        "Go to Login": "Pumunta sa Login",
        "Go to online login": "Pumunta sa online login",
        "Signing in...": "Nagma-sign in...",
        "Enter your username and password.": "Ilagay ang iyong username at password.",
        "Verifying offline access on this device…": "Bine-verify ang offline access sa device na ito…",
        "Offline access expired. Reconnect and sign in online again.": "Nag-expire ang offline access. Magkonekta muli at mag-sign in online.",
        "Offline access could not be confirmed. Please try again.": "Hindi makumpirma ang offline access. Pakisubukan muli.",
        "No saved offline page found for this account. Connect to the internet and open your dashboard once.": "Walang nai-save na offline page para sa account na ito. Kumonekta sa internet at buksan ang dashboard nang isang beses.",
        "Unable to sign in offline. Please try again.": "Hindi makapag-sign in offline. Pakisubukan muli.",
        "Offline login is not available on this device. Connect to the internet and sign in online once.": "Hindi available ang offline login sa device na ito. Kumonekta sa internet at mag-sign in online nang isang beses.",

        "Internet is needed to save changes. Please reconnect and try again.": "Kailangan ng internet para ma-save ang mga pagbabago. Pakikonekta muli at subukang muli.",
        "Kailangan ng internet para ma-save ang changes. Please reconnect and try again.": "Kailangan ng internet para ma-save ang mga pagbabago. Pakikonekta muli at subukang muli.",
        "This page is not available offline in your current active session.": "Hindi available ang pahinang ito offline sa iyong kasalukuyang aktibong session.",

        "Notification": "Paalala",
        "Please check": "Paki-check",
        "Success": "Tagumpay",
        "Are you sure?": "Sigurado ka ba?",
        "Please confirm this action.": "Paki-kumpirma ang aksyong ito.",
        "Confirm": "Kumpirma",
        "OK": "OK",
        "Error": "Error",
        "Unable to Load Order": "Hindi Ma-load ang Order",
        "Please try again later.": "Pakisubukan muli mamaya.",
        "Session expired. Please log in again.": "Nag-expire ang session. Mag-log in muli.",
        "Your session expired. Please log in again.": "Nag-expire ang iyong session. Mag-log in muli.",
        "Invalid request.": "Hindi wastong kahilingan.",
        "Unable to save changes.": "Hindi ma-save ang mga pagbabago.",
        "Saved successfully.": "Matagumpay na nai-save.",
        "Deleted successfully.": "Matagumpay na natanggal.",
        "Item added to cart.": "Naidagdag ang item sa kart.",
        "Cart updated.": "Na-update ang kart.",
        "Order placed successfully.": "Matagumpay na naipalagay ang order.",
        "Message sent.": "Naipadala ang mensahe.",
        "Please complete all checkout information.": "Pakilahat ang lahat ng impormasyon sa pag-checkout.",
        "Please enter a valid address and an 11-digit mobile number (09XXXXXXXXX).": "Maglagay ng wastong address at 11-digit na mobile number (09XXXXXXXXX).",
        "Please enter a valid full name (letters, spaces, and . , ' - only).": "Maglagay ng wastong buong pangalan (mga letra, espasyo, at . , ' - lamang).",
        "Unable to load your order right now. Please try again later.": "Hindi ma-load ang iyong order sa ngayon. Pakisubukan muli mamaya.",

        "N/A": "N/A",
        "ID": "ID",
        "Action": "Aksyon",
        "Actions": "Mga Aksyon",
        "Active": "Aktibo",
        "Date": "Petsa",

        "Please complete all fields.": "Pakilahat ang lahat ng field.",
        "Password must not start or end with spaces.": "Ang password ay hindi dapat magsimula o magtapos sa espasyo.",
        "Username must be 3-50 characters using letters, numbers, or underscores.": "Ang username ay dapat 3-50 na character gamit ang letra, numero, o underscore.",
        "Password must be at least 8 characters.": "Ang password ay dapat hindi bababa sa 8 character.",
        "Passwords do not match.": "Hindi tugma ang mga password.",
        "Username is already taken.": "Ginamit na ang username na ito.",
        "Username is already taken. Please choose another.": "Ginamit na ang username na ito. Pumili ng iba.",
        "Registration failed. Please try again.": "Nabigo ang pagrehistro. Pakisubukan muli.",
        "Account created successfully! You can now log in.": "Matagumpay na nagawa ang account! Maaari ka nang mag-log in.",
        "Invalid username or password.": "Hindi wastong username o password.",
        "Invalid form request. Please refresh the page and try again.": "Hindi wastong kahilingan sa form. I-refresh ang pahina at subukang muli.",
        "Unable to load product details right now. Please try again later.": "Hindi ma-load ang mga detalye ng produkto sa ngayon. Pakisubukan muli mamaya.",
        "Unable to load products right now. Please try again later.": "Hindi ma-load ang mga produkto sa ngayon. Pakisubukan muli mamaya.",
        "Please enter a valid quantity.": "Maglagay ng wastong dami.",
        "Requested quantity is greater than available stock.": "Ang hiniling na dami ay higit pa sa available na stock.",
        "No Owner account is available.": "Walang available na account ng may-ari.",
        "Message sent successfully.": "Matagumpay na naipadala ang mensahe.",
        "Unable to process your request right now. Please try again later.": "Hindi maproseso ang iyong kahilingan sa ngayon. Pakisubukan muli mamaya.",
        "Please complete all required fields.": "Pakilahat ang lahat ng kinakailangang field.",
        "Please enter valid product information.": "Maglagay ng wastong impormasyon ng produkto.",
        "Unable to add the product. Please try again.": "Hindi maidagdag ang produkto. Pakisubukan muli.",
        "Unable to update the product. Please try again.": "Hindi ma-update ang produkto. Pakisubukan muli.",
        "Please enter valid stock and price values.": "Maglagay ng wastong halaga ng stock at presyo.",
        "Unable to update the stock and price. Please try again.": "Hindi ma-update ang stock at presyo. Pakisubukan muli.",
        "Unable to delete this product. It is still linked to an active or completed order.": "Hindi matanggal ang produktong ito. Nakakabit pa ito sa isang aktibo o tapos na order.",
        "Unable to delete this product. It may be linked to an order.": "Hindi matanggal ang produktong ito. Maaaring nakakabit ito sa isang order.",
        "Unable to delete this product. Please try again.": "Hindi matanggal ang produktong ito. Pakisubukan muli.",
        "Invalid product selected.": "Hindi wastong produkto ang napili.",
        "Product added successfully.": "Matagumpay na nadagdag ang produkto.",
        "Product updated successfully.": "Matagumpay na na-update ang produkto.",
        "Inventory updated successfully.": "Matagumpay na na-update ang imbentaryo.",
        "Product deleted successfully.": "Matagumpay na natanggal ang produkto.",
        "Please complete all required purchase fields.": "Pakilahat ang lahat ng kinakailangang field ng pagbili.",
        "Quantity, weight, and cost must be valid numbers (cost cannot be negative).": "Ang dami, timbang, at gastos ay dapat wastong numero (hindi maaaring negatibo ang gastos).",
        "Number of pigs must be a whole number.": "Ang bilang ng baboy ay dapat buong numero.",
        "Please enter a valid purchase date.": "Maglagay ng wastong petsa ng pagbili.",
        "Please enter an 11-digit mobile number (09XXXXXXXXX). Numbers only.": "Maglagay ng 11-digit na mobile number (09XXXXXXXXX). Mga numero lamang.",
        "Pig purchase recorded successfully.": "Matagumpay na naitala ang pagbili ng baboy.",
        "Unable to save the pig purchase right now. Please try again.": "Hindi mai-save ang pagbili ng baboy sa ngayon. Pakisubukan muli.",
        "Invalid purchase record.": "Hindi wastong talaan ng pagbili.",
        "Pig purchase deleted successfully.": "Matagumpay na natanggal ang pagbili ng baboy.",
        "Unable to delete the pig purchase right now. Please try again.": "Hindi matanggal ang pagbili ng baboy sa ngayon. Pakisubukan muli.",
        "Invalid order selected.": "Hindi wastong order ang napili.",
        "Invalid order status.": "Hindi wastong status ng order.",
        "Order status updated successfully.": "Matagumpay na na-update ang status ng order.",
        "Unable to update the order status. Please try again.": "Hindi ma-update ang status ng order. Pakisubukan muli.",
        "Please select a valid payment method.": "Pumili ng wastong paraan ng pagbabayad.",
        "Invalid uploaded file.": "Hindi wastong na-upload na file.",
        "Invalid image file.": "Hindi wastong file ng imahe.",
        "Please complete all chicken batch fields.": "Pakilahat ang lahat ng field ng batch ng manok.",
        "Please enter valid chicken batch values.": "Maglagay ng wastong halaga para sa batch ng manok.",
        "Heads, age, and losses must be whole numbers.": "Ang bilang ng ulo, edad, at pagkawala ay dapat buong numero.",
        "Losses/Mortality cannot exceed the number of heads.": "Ang pagkawala/pagkamatay ay hindi maaaring lumampas sa bilang ng ulo.",
        "Batch ID already exists.": "Ginamit na ang ID ng batch na ito.",
        "Chicken batch record saved successfully.": "Matagumpay na nai-save ang talaan ng batch ng manok.",
        "Unable to save the chicken batch right now. Please try again.": "Hindi mai-save ang batch ng manok sa ngayon. Pakisubukan muli.",
        "Please complete all feed consumption fields.": "Pakilahat ang lahat ng field ng pagkonsumo ng pagkain.",
        "Please enter valid feed consumption values.": "Maglagay ng wastong halaga ng pagkonsumo ng pagkain.",
        "Please select a valid chicken batch.": "Pumili ng wastong batch ng manok.",
        "Please enter a valid feed date.": "Maglagay ng wastong petsa ng pagkain.",
        "This exact feed consumption record already exists.": "Mayroon na ang eksaktong talaan ng pagkonsumo ng pagkain na ito.",
        "Feed consumption saved successfully.": "Matagumpay na nai-save ang pagkonsumo ng pagkain.",
        "Unable to save the feed consumption right now. Please try again.": "Hindi mai-save ang pagkonsumo ng pagkain sa ngayon. Pakisubukan muli.",
        "Reply sent successfully.": "Matagumpay na naipadala ang sagot.",
        "Invalid payload.": "Hindi wastong datos.",
        "Invalid message.": "Hindi wastong mensahe.",
        "Invalid order details.": "Hindi wastong detalye ng order.",
        "Invalid order item.": "Hindi wastong item ng order.",
        "Invalid offline action key.": "Hindi wastong offline action key.",
        "Invalid idempotency key.": "Hindi wastong idempotency key.",
        "Invalid offline product action.": "Hindi wastong offline product action.",
        "Invalid product details.": "Hindi wastong detalye ng produkto.",
        "Invalid offline product delete.": "Hindi wastong offline product delete.",
        "Invalid offline product update.": "Hindi wastong offline product update.",

        "Offline and pending actions status": "Status ng offline at mga nakabinbing aksyon",
        "Pending on this device": "Nakabinbay sa device na ito",
        "Close pending list": "Isara ang listahan ng nakabinbay",
        "These send automatically when the connection and session are valid. Items needing sign-in stay here until you log in again.": "Awtomatikong ipinapadala ang mga ito kapag wasto ang koneksyon at session. Ang mga nangangailangan ng pag-sign in ay nananatili rito hangga't hindi ka pa nag-log in muli.",
        "Online": "Online",
        "Checking…": "Ninusuri…",
        "Offline": "Offline",
        "Offline · Pending": "Offline · Nakabinbay",
        "Online · Syncing…": "Online · Nag-si-sync…",
        "Online · Needs attention": "Online · Kailangang suriin",
        "Online · Sign in to sync": "Online · Mag-sign in para mag-sync",
        "Online · Pending": "Online · Nakabinbay",
        "Order": "Order",
        "Message": "Mensahe",
        "Product": "Produkto",
        "Product update": "Pag-update ng produkto",
        "Product delete": "Pag-delete ng produkto",
        "Review": "Suriin",
        "Sign in to sync": "Mag-sign in para mag-sync",
        "Different account": "Iba't ibang account",
        "Needs attention": "Kailangang suriin",
        "Waiting": "Hintayin",
        "Nothing is waiting.": "Walang nakabinbay.",
        "Product #": "Produkto #",
        "Retry": "Subukan muli",
        "Remove": "Tanggalin",
        "Showing cached products. Prices and stock may be out of date; the server will recheck them when you order.": "Nagpapakita ng naka-cache na mga produkto. Maaaring luma na ang presyo at stock; muling susuriin ng server kapag nag-order ka.",

        "Saved shop overview. Information may be outdated.": "Nai-save na pangkalahatang-ideya ng shop. Maaaring luma na ang impormasyon.",
        "Products / Inventory": "Mga Produkto / Imbentaryo",
        "Saved products and inventory. Changes require internet.": "Nai-save na mga produkto at imbentaryo. Ang mga pagbabago ay nangangailangan ng internet.",
        "Recently saved orders. Live order changes require internet.": "Mga kamakailang nai-save na order. Ang live na pagbabago ay nangangailangan ng internet.",
        "Recently saved conversations. Replies require internet.": "Mga kamakailang nai-save na pag-uusap. Ang mga sagot ay nangangailangan ng internet.",
        "Saved report snapshot. Live report filters and updates require internet.": "Nai-save na snapshot ng ulat. Ang live filters at updates ay nangangailangan ng internet.",
        "Saved chicken batches and feed records. Changes require internet.": "Nai-save na mga batch ng manok at talaan ng pagkain. Ang mga pagbabago ay nangangailangan ng internet.",
        "Pig Records": "Mga Talaan ng Baboy",
        "Saved pig purchase records. Changes require internet.": "Nai-save na mga talaan ng pagbili ng baboy. Ang mga pagbabago ay nangangailangan ng internet.",
        "Saved product catalog. Prices and stock are checked online when you order.": "Nai-save na katalogo ng mga produkto. Sinusuri online ang presyo at stock kapag nag-order ka.",
        "Saved product information. Ordering requires internet.": "Nai-save na impormasyon ng produkto. Ang pag-order ay nangangailangan ng internet.",
        "Your saved conversation with the owner. Replies require internet.": "Ang iyong nai-save na pag-uusap sa may-ari. Ang mga sagot ay nangangailangan ng internet.",
        "Order History": "Kasaysayan ng Order",
        "Recently saved orders. Live updates require internet.": "Mga kamakailang nai-save na order. Ang live updates ay nangangailangan ng internet.",
        "Saved data only.": "Nai-save na datos lamang.",
        "No saved snapshot is available yet. Connect online and sign in to refresh offline data.": "Wala pang available na nai-save na snapshot. Kumonekta online at mag-sign in para i-refresh ang offline data.",
        "Products": "Mga Produkto",
        "Chicken": "Manok",
        "Total orders": "Kabuuang order",
        "Total sales": "Kabuuang benta",
        "Recent order history is not available offline yet.": "Hindi pa available offline ang kamakailang kasaysayan ng order.",
        "Total": "Kabuuan",
        "View only. Inventory changes require an internet connection.": "View only. Ang mga pagbabago sa imbentaryo ay nangangailangan ng internet.",
        "No saved products are available offline yet. Connect online and sign in to refresh inventory.": "Wala pang available na nai-save na produkto offline. Kumonekta online at mag-sign in para i-refresh ang imbentaryo.",
        "Name": "Pangalan",
        "No saved orders are available offline yet.": "Wala pang available na nai-save na order offline.",
        "Item details unavailable": "Hindi available ang mga detalye ng item",
        "Items": "Mga Item",
        "No saved conversations are available offline yet.": "Wala pang available na nai-save na pag-uusap offline.",
        "Conversation": "Pag-uusap",
        "Owner replies require internet access.": "Ang mga sagot ng may-ari ay nangangailangan ng internet.",
        "This conversation has no saved messages offline.": "Walang nai-save na mensahe ang pag-uusap na ito offline.",
        "No saved report is available offline yet. Connect online and sign in to refresh reports.": "Wala pang available na nai-save na ulat offline. Kumonekta online at mag-sign in para i-refresh ang mga ulat.",
        "Summary": "Buod",
        "Total Expenses": "Kabuuang Gastos",
        "Pig Cost": "Gastos sa Baboy",
        "Feed Cost": "Gastos sa Pagkain",
        "Daily Sales": "Araw-araw na Benta",
        "No saved sales data for this period.": "Walang nai-save na datos ng benta para sa panahong ito.",
        "Sales": "Benta",
        "Chicken Mortality": "Pagkamatay ng Manok",
        "No saved mortality records for this period.": "Walang nai-save na talaan ng pagkamatay para sa panahong ito.",
        "Batch": "Batch",
        "Heads": "Bilang ng Ulo",
        "Losses": "Mga Pagkawala",
        "Inventory Summary": "Buod ng Imbentaryo",
        "No saved inventory summary available.": "Walang available na nai-save na buod ng imbentaryo.",
        "Total Stock": "Kabuuang Stock",
        "View only. Chicken and feed records require internet to add or change.": "View only. Ang mga talaan ng manok at pagkain ay nangangailangan ng internet para idagdag o baguhin.",
        "Chicken Batches": "Mga Batch ng Manok",
        "No saved chicken batches are available offline yet.": "Wala pang available na nai-save na batch ng manok offline.",
        "Age (days)": "Edad (araw)",
        "Weight": "Timbang",
        "No saved feed records are available offline yet.": "Wala pang available na nai-save na talaan ng pagkain offline.",
        "Sacks": "Mga Sako",
        "View only. Pig purchase records require internet to add or change.": "View only. Ang mga talaan ng pagbili ng baboy ay nangangailangan ng internet para idagdag o baguhin.",
        "Pig Purchases": "Mga Pagbili ng Baboy",
        "No saved pig purchase records are available offline yet.": "Wala pang available na nai-save na talaan ng pagbili ng baboy offline.",
        "Supplier": "Supplier",
        "Contact": "Kontak",
        "Pigs": "Mga Baboy",
        "The product catalog is not available offline yet. Connect online and sign in to refresh it.": "Hindi pa available offline ang katalogo ng mga produkto. Kumonekta online at mag-sign in para i-refresh ito.",
        "View Details": "Tingnan ang Mga Detalye",
        "This product is not in the saved catalog. Connect online to view current products.": "Hindi ito nasa nai-save na katalogo. Kumonekta online para makita ang kasalukuyang mga produkto.",
        "No description available.": "Walang available na paglalarawan.",
        "View only. Ordering requires an internet connection.": "View only. Ang pag-order ay nangangailangan ng internet.",
        "View only. Replying requires an internet connection.": "View only. Ang pagreply ay nangangailangan ng internet.",
        "No saved messages are available offline yet.": "Wala pang available na nai-save na mensahe offline.",
        "Placed:": "Inilagay:",
        "Item details unavailable offline.": "Hindi available offline ang mga detalye ng item.",
        "Owner · Offline": "May-ari · Offline",
        "Customer · Offline": "Kliyente · Offline",
        "Remove remembered offline access? Pending actions will stay on this device.": "Tanggalin ang naalalaang offline access? Mananatili sa device na ito ang mga nakabinbing aksyon.",
        "Signing in…": "Nagma-sign in…",
        "Checking saved credentials…": "Ninusuri ang nai-save na credentials…",
        "Offline sign-in is not available. Connect to the internet and sign in online again.": "Hindi available ang offline sign-in. Kumonekta sa internet at mag-sign in online muli.",
        "Back online — updating…": "Bumalik online — nag-a-update…",
        "Unable to verify your connection.": "Hindi ma-verify ang iyong koneksyon.",
        "Connectivity uncertain.": "Hindi tiyak ang koneksyon.",
        "Unable to verify your session.": "Hindi ma-verify ang iyong session.",
        "Please sign in again with the same account.": "Mag-sign in muli gamit ang parehong account.",
        "Unable to save subscription.": "Hindi mai-save ang subscription.",
        "Unable to load push configuration.": "Hindi ma-load ang push configuration.",

        "Paid": "Bayad na",
        "Rejected": "Tinanggihan",
        "Your GCash payment proof is awaiting verification by the 2PTrade owner.": "Ang patunay ng iyong pagbabayad sa GCash ay hinihintay ang beripikasyon ng may-ari ng 2PTrade.",
        "Please upload your GCash payment screenshot.": "Paki-upload ang screenshot ng iyong pagbabayad sa GCash.",
        "Payment screenshot must not exceed 5 MB.": "Ang screenshot ng pagbabayad ay hindi dapat lumampas sa 5 MB.",
        "One of the products is no longer available.": "Isa sa mga produkto ay hindi na available.",
        "Unable to update stock for a product. Please try again.": "Hindi ma-update ang stock ng isang produkto. Pakisubukan muli.",
        "Unable to save payment screenshot. Please try again.": "Hindi mai-save ang screenshot ng pagbabayad. Pakisubukan muli.",
        "Something went wrong while placing your order.": "May nangyaring mali habang inilalagay ang iyong order.",
        "Copied": "Nakopya",
        "Try again": "Subukan muli",
        "Enter your complete delivery address": "Ilagay ang kumpletong tirahan ng paghahatid",
        "Toggle sidebar": "I-toggle ang sidebar",
        "Session refreshed. Please log in again.": "Na-refresh ang session. Mag-log in muli.",
        "Unable to log in right now. Please try again.": "Hindi makapag-log in sa ngayon. Pakisubukan muli.",
        "Product Not Found": "Hindi Natagpuan ang Produkto",
        "Unable to Load Product": "Hindi Ma-load ang Produkto",
        "The product ID is invalid.": "Hindi wasto ang ID ng produkto.",
        "This product is not available.": "Hindi available ang produktong ito.",
        "Unknown batch": "Hindi kilalang batch",
        "Delete this pig purchase record? This action cannot be undone.": "Tanggalin ang talaan ng pagbili ng baboy na ito? Hindi na ito maibabalik.",
        "Delete record?": "Tanggalin ang talaan?",
        "Order not found.": "Hindi natagpuan ang order.",
        "This status change is not allowed.": "Hindi pinapayagan ang pagbabagong ito ng status.",
        "Unable to restock product.": "Hindi ma-restock ang produkto.",
        "Your 2PTrade order is Ready": "Handa na ang iyong order sa 2PTrade",
        "Please enter a valid reply.": "Maglagay ng wastong sagot.",
        "Reply is too long. Please limit it to 5000 characters.": "Masyadong mahaba ang sagot. Limitahan ito sa 5000 character.",
        "Conversation not found.": "Hindi natagpuan ang pag-uusap.",
        "Unable to send your reply right now. Please try again.": "Hindi maipadala ang iyong sagot sa ngayon. Pakisubukan muli.",
        "Please enter valid dates in Y-m-d format.": "Maglagay ng wastong petsa sa format na Y-m-d.",
        "Start date must not be later than the end date.": "Ang petsa ng simula ay hindi dapat mas huli sa petsa ng pagtatapos.",
        "Unable to load report data. Please try again later.": "Hindi ma-load ang datos ng ulat. Pakisubukan muli mamaya.",
        "Select a product row first before editing or deleting.": "Pumili muna ng produkto bago i-edit o tanggalin.",
        "Delete product?": "Tanggalin ang produkto?",
        "Update Product": "I-update ang Produkto",
        "Save Product": "I-save ang Produkto",
        "Search meat/cut...": "Maghanap ng karne/hiwa...",
        "Offline access": "Offline access",
        "Checking this device…": "Sinusuri ang device na ito…",
        "Enable Offline Access": "I-enable ang Offline Access",
        "Remove from this device": "Alisin sa device na ito",
        "Confirm password": "Kumpirmahin ang password",
        "Enable on this device": "I-enable sa device na ito",
        "Verifying…": "Bine-verify…",
        "Verifying your online session…": "Bine-verify ang iyong online session…",
        "This browser does not support offline access.": "Hindi sinusuportahan ng browser na ito ang offline access.",
        "Enable offline access to use this device without internet.": "I-enable ang offline access para magamit ang device na ito nang walang internet.",
        "Offline access is locked. Sign in online to restore it.": "Naka-lock ang offline access. Mag-sign in online para maibalik ito.",
        "Offline access expired. Sign in online to renew it.": "Nag-expire ang offline access. Mag-sign in online para i-renew ito.",
        "Offline access is enabled on this device.": "Naka-enable ang offline access sa device na ito.",
        "Offline access was removed. Pending actions were kept.": "Inalis ang offline access. Nanatili ang mga nakabinbing aksyon.",
        "Unable to verify your session. Please reload the page.": "Hindi ma-verify ang iyong session. I-reload ang pahina.",
        "Unable to check offline access on this device.": "Hindi masuri ang offline access sa device na ito.",
        "Offline access is not supported in this browser.": "Hindi sinusuportahan ang offline access sa browser na ito.",
        "IndexedDB is not available.": "Hindi available ang IndexedDB.",
        "Close other 2PTrade tabs and reload this page.": "Isara ang iba pang tab ng 2PTrade at i-reload ang pahinang ito.",
        "Online verification is required before enrollment.": "Kailangan muna ang online verification bago mag-enroll.",
        "Your online session expired. Please log in again.": "Nag-expire ang iyong online session. Mag-log in muli.",
        "Unable to confirm your account. Please try again.": "Hindi makumpirma ang iyong account. Pakisubukan muli.",
        "Unable to enable offline access. Please try again.": "Hindi ma-enable ang offline access. Pakisubukan muli.",
        "Remove remembered offline access from this device? Pending actions stay here.": "Tanggalin ang naalalaang offline access mula sa device na ito? Mananatili rito ang mga nakabinbing aksyon.",
        "No offline access found on this device for this account. Connect to the internet and sign in online once to enable offline access.": "Walang natagpuang offline access sa device na ito para sa account na ito. Kumonekta sa internet at mag-sign in online nang isang beses para ma-enable ang offline access.",
        "Too many attempts. Connect to the internet and sign in online to restore offline access.": "Masyadong maraming pagtatangka. Kumonekta sa internet at mag-sign in online para maibalik ang offline access.",
        "Unable to verify your session. Nothing was sent.": "Hindi ma-verify ang iyong session. Walang naipadala.",
        "Sign in with the account saved on this device.": "Mag-sign in gamit ang account na naka-save sa device na ito.",
        "This account role does not match the offline session.": "Hindi tugma ang role ng account na ito sa offline session.",
        "Offline access changed. Sign in online again.": "Nagbago ang offline access. Mag-sign in online muli.",
        "Unable to verify offline access. Nothing was sent.": "Hindi ma-verify ang offline access. Walang naipadala.",
        "Offline viewing is read-only. Reconnect to make changes.": "Read-only ang offline viewing. Magkonekta muli para makagawa ng pagbabago.",
        "Sign in again before saving an offline action.": "Mag-sign in muli bago mag-save ng offline na aksyon.",
        "Session expired. Sign in again to sync.": "Nag-expire ang session. Mag-sign in muli para mag-sync.",
        "Offline access is not valid. Nothing was sent.": "Hindi wasto ang offline access. Walang naipadala.",
        "Sign in with the account that saved this action.": "Mag-sign in gamit ang account na nag-save ng aksyong ito.",
        "This action belongs to a different account role.": "Ang aksyong ito ay nabibilang sa ibang role ng account.",
        "This action needs review.": "Kailangang suriin ang aksyong ito.",
        "Server rejected this action.": "Tinanggihan ng server ang aksyong ito.",
        "Unable to reach the server.": "Hindi maabot ang server.",
        "Sign in again before saving a local cart.": "Mag-sign in muli bago mag-save ng lokal na cart.",
        "Invalid offline cart item.": "Hindi wastong item ng offline cart.",
        "Reconnecting to the server. Please try again in a moment.": "Kumokonekta muli sa server. Pakisubukan muli mamaya.",
        "Unable to verify your session. Nothing was saved.": "Hindi ma-verify ang iyong session. Walang nai-save.",
        "Please sign in with the same account and role.": "Mag-sign in gamit ang parehong account at role.",
        "Unable to connect. Please try again.": "Hindi makakonekta. Pakisubukan muli.",
        "Please enter a message of 1 to 5000 characters.": "Maglagay ng mensahe na 1 hanggang 5000 character.",
        "Unable to prepare the payment upload folder.": "Hindi maihanda ang folder para sa pag-upload ng bayad.",
        "Offline login is not available on this device. Connect to the internet and sign in online once.": "Hindi available ang offline login sa device na ito. Kumonekta sa internet at mag-sign in online nang isang beses.",
        "Offline access expired. Reconnect and sign in online again.": "Nag-expire ang offline access. Kumonekta muli at mag-sign in online muli.",
        "Offline access could not be confirmed. Please try again.": "Hindi makumpirma ang offline access. Pakisubukan muli.",
        "No saved offline page found for this account. Connect to the internet and open your dashboard once.": "Walang nai-save na offline page para sa account na ito. Kumonekta sa internet at buksan ang iyong dashboard nang isang beses.",
        "Customer #": "Kliyente #"
    };

    var REVERSE = null;
    function reverseCore(value) {
        if (!value) return value;
        if (!REVERSE) {
            REVERSE = {};
            Object.keys(PHRASES).forEach(function (english) {
                var filipino = PHRASES[english];
                if (!Object.prototype.hasOwnProperty.call(REVERSE, filipino)) {
                    REVERSE[filipino] = english;
                }
            });
        }
        if (Object.prototype.hasOwnProperty.call(REVERSE, value)) {
            return REVERSE[value];
        }
        for (var i = 0; i < REVERSE_PATTERNS.length; i += 1) {
            var match = value.match(REVERSE_PATTERNS[i][0]);
            if (match) {
                return REVERSE_PATTERNS[i][1](match);
            }
        }
        return value;
    }

    function reverseValue(value) {
        if (typeof value !== 'string') return value;
        var leading = (value.match(/^\s*/) || [''])[0];
        var trailing = (value.match(/\s*$/) || [''])[0];
        var core = value.slice(leading.length, value.length - trailing.length);
        if (!core) return value;
        var reversed = reverseCore(core);
        return reversed === core ? value : leading + reversed + trailing;
    }

    // Dynamic labels that include values supplied by the page or user.
    var PATTERNS = [
        [/^Quantity \((.*)\)$/, function (m) { return "Dami (" + m[1] + ")"; }],
        [/^Maximum available stock:\s*(.+)$/, function (m) { return "Pinakamataas na available na stock: " + m[1]; }],
        [/^Total products:\s*(.+)$/, function (m) { return "Kabuuang produkto: " + m[1]; }],
        [/^Total Orders:\s*(.+)$/, function (m) { return "Kabuuang Order: " + m[1]; }],
        [/^Replies are limited to (\d+) characters\.$/, function (m) { return "Ang mga sagot ay limitado sa " + m[1] + " character."; }],
        [/^Inc\.\s*₱\s*(.+?)\s*delivery$/i, function (m) { return "Kasama ang ₱" + m[1] + " na bayad sa paghahatid"; }],
        [/^Welcome,\s*(.+)$/, function (m) { return "Maligayang pagdating, " + m[1]; }],
        [/^Invalid quantity for (.+)\.$/, function (m) { return "Hindi wastong dami para sa " + m[1] + "."; }],
        [/^Connection status: (.+)$/, function (m) { return "Status ng koneksyon: " + m[1]; }],
        [/^Saved (.+)\. Offline information may be outdated\.$/, function (m) { return "Nai-save ang " + m[1] + ". Maaaring luma na ang impormasyong offline."; }],
        [/^View only\. This is a saved report snapshot for (.*?) to (.*?)\. Live filters and updates require internet\.$/, function (m) { return "View only. Ito ay nai-save na snapshot ng ulat para sa " + m[1] + " hanggang " + m[2] + ". Ang live filters at updates ay nangangailangan ng internet."; }],
        [/^Customer #(\d+)$/, function (m) { return "Kliyente #" + m[1]; }],
        [/^Status: (.+)$/, function (m) { return "Status: " + m[1]; }],
        [/^Placed: (.+)$/, function (m) { return "Inilagay: " + m[1]; }],
        [/^Saved stock: (.+)$/, function (m) { return "Nai-save na stock: " + m[1]; }],
        [/^Not enough stock for (.+)\.$/, function (m) { return "Hindi sapat ang stock para sa " + m[1] + "."; }],
        [/^Selected Product ID: #(\d+)$/, function (m) { return "Napiling ID ng Produkto: #" + m[1]; }],
        [/^Product #(\d+)$/, function (m) { return "Produkto #" + m[1]; }],
        [/^Order #(\d+)$/, function (m) { return "Order #" + m[1]; }],
        [/^Delete “(.+)” \(Product #(\d+)\)\? This action cannot be undone\.$/, function (m) { return "Tanggalin ang “" + m[1] + "” (Produkto #" + m[2] + ")? Hindi na ito maibabalik."; }],
        [/^Stock quantity for (.+)$/, function (m) { return "Dami ng stock para sa " + m[1]; }],
        [/^Price for (.+)$/, function (m) { return "Presyo para sa " + m[1]; }],
        [/^Order #(\d+) is ready\. Tap to view your orders\.$/, function (m) { return "Handa na ang order #" + m[1] + ". I-tap para tingnan ang iyong mga order."; }],
        [/^Quantity:\s*(.+)$/, function (m) { return "Dami: " + m[1]; }],
        [/^Age \(days\):\s*(.+)$/, function (m) { return "Edad (araw): " + m[1]; }],
        [/^No\. of heads:\s*(.+)$/, function (m) { return "Bilang ng ulo: " + m[1]; }],
        [/^Weight \(kg\):\s*(.+)$/, function (m) { return "Timbang (kg): " + m[1]; }],
        [/^Total cost \(₱\):\s*(.+)$/, function (m) { return "Kabuuang gastos (₱): " + m[1]; }],
        [/^From:\s*(.+)$/, function (m) { return "Mula: " + m[1]; }],
        [/^To:\s*(.+)$/, function (m) { return "Para kay: " + m[1]; }],
        [/^(.+) · JPG, PNG, or WEBP only\. Maximum file size: 5 MB\.$/, function (m) { return m[1] + " · JPG, PNG, o WEBP lang. Pinakamataas na laki: 5 MB."; }],
        [/^You\s*·$/, function () { return "Ikaw ·"; }]
    ];

    var REVERSE_PATTERNS = [
        [/^Dami \((.*)\)$/, function (m) { return "Quantity (" + m[1] + ")"; }],
        [/^Pinakamataas na available na stock:\s*(.+)$/, function (m) { return "Maximum available stock: " + m[1]; }],
        [/^Kabuuang produkto:\s*(.+)$/, function (m) { return "Total products: " + m[1]; }],
        [/^Kabuuang Order:\s*(.+)$/, function (m) { return "Total Orders: " + m[1]; }],
        [/^Ang mga sagot ay limitado sa (\d+) character\.$/, function (m) { return "Replies are limited to " + m[1] + " characters."; }],
        [/^Kasama ang ₱(.+?) na bayad sa paghahatid$/i, function (m) { return "Inc. ₱" + m[1] + " delivery"; }],
        [/^Maligayang pagdating,\s*(.+)$/, function (m) { return "Welcome, " + m[1]; }],
        [/^Hindi wastong dami para sa (.+)\.$/, function (m) { return "Invalid quantity for " + m[1] + "."; }],
        [/^Status ng koneksyon: (.+)$/, function (m) { return "Connection status: " + m[1]; }],
        [/^Nai-save ang (.+)\. Maaaring luma na ang impormasyong offline\.$/, function (m) { return "Saved " + m[1] + ". Offline information may be outdated."; }],
        [/^View only\. Ito ay nai-save na snapshot ng ulat para sa (.*?) hanggang (.*?)\. Ang live filters at updates ay nangangailangan ng internet\.$/, function (m) { return "View only. This is a saved report snapshot for " + m[1] + " to " + m[2] + ". Live filters and updates require internet."; }],
        [/^Kliyente #(\d+)$/, function (m) { return "Customer #" + m[1]; }],
        [/^Inilagay: (.+)$/, function (m) { return "Placed: " + m[1]; }],
        [/^Nai-save na stock: (.+)$/, function (m) { return "Saved stock: " + m[1]; }],
        [/^Hindi sapat ang stock para sa (.+)\.$/, function (m) { return "Not enough stock for " + m[1] + "."; }],
        [/^Napiling ID ng Produkto: #(\d+)$/, function (m) { return "Selected Product ID: #" + m[1]; }],
        [/^Produkto #(\d+)$/, function (m) { return "Product #" + m[1]; }],
        [/^Tanggalin ang “(.+)” \(Produkto #(\d+)\)\? Hindi na ito maibabalik\.$/, function (m) { return "Delete “" + m[1] + "” (Product #" + m[2] + ")? This action cannot be undone."; }],
        [/^Dami ng stock para sa (.+)$/, function (m) { return "Stock quantity for " + m[1]; }],
        [/^Presyo para sa (.+)$/, function (m) { return "Price for " + m[1]; }],
        [/^Handa na ang order #(\d+)\. I-tap para tingnan ang iyong mga order\.$/, function (m) { return "Order #" + m[1] + " is ready. Tap to view your orders."; }],
        [/^Dami: (.+)$/, function (m) { return "Quantity: " + m[1]; }],
        [/^Edad \(araw\): (.+)$/, function (m) { return "Age (days): " + m[1]; }],
        [/^Bilang ng ulo: (.+)$/, function (m) { return "No. of heads: " + m[1]; }],
        [/^Timbang \(kg\): (.+)$/, function (m) { return "Weight (kg): " + m[1]; }],
        [/^Kabuuang gastos \(₱\): (.+)$/, function (m) { return "Total cost (₱): " + m[1]; }],
        [/^Mula: (.+)$/, function (m) { return "From: " + m[1]; }],
        [/^Para kay: (.+)$/, function (m) { return "To: " + m[1]; }],
        [/^(.+) · JPG, PNG, o WEBP lang\. Pinakamataas na laki: 5 MB\.$/, function (m) { return m[1] + " · JPG, PNG, or WEBP only. Maximum file size: 5 MB."; }],
        [/^Ikaw ·$/, function () { return "You ·"; }]
    ];

    function readStoredLanguage() {
        try {
            var saved = localStorage.getItem(STORAGE_KEY);
            if (saved === 'fil' || saved === 'en') return saved;
        } catch (e) {}

        try {
            var parts = document.cookie.split(';');
            for (var i = 0; i < parts.length; i += 1) {
                var part = parts[i].trim();
                if (part.indexOf(COOKIE_NAME + '=') === 0) {
                    var value = part.slice(COOKIE_NAME.length + 1);
                    return value === 'fil' ? 'fil' : 'en';
                }
            }
        } catch (e) {}

        return 'en';
    }

    function translateCore(value) {
        if (!value) return value;
        if (Object.prototype.hasOwnProperty.call(PHRASES, value)) {
            return PHRASES[value];
        }
        for (var i = 0; i < PATTERNS.length; i += 1) {
            var match = value.match(PATTERNS[i][0]);
            if (match) {
                return PATTERNS[i][1](match);
            }
        }
        return value;
    }

    function translateValue(value, language) {
        if (typeof value !== 'string' || (language || current) === 'en') return value;
        var leading = (value.match(/^\s*/) || [''])[0];
        var trailing = (value.match(/\s*$/) || [''])[0];
        var core = value.slice(leading.length, value.length - trailing.length);
        if (!core) return value;
        return leading + translateCore(core) + trailing;
    }

    function renderValue(original, language) {
        return (language || current) === 'fil'
            ? translateValue(original, 'fil')
            : original;
    }

    var originalText = typeof WeakMap === 'function' ? new WeakMap() : null;
    var originalAttrs = typeof WeakMap === 'function' ? new WeakMap() : null;
    var originalTitle = null;

    function isSkipped(node) {
        var el = node && node.nodeType === 3 ? node.parentElement : node;
        while (el && el.nodeType === 1) {
            if (el.hasAttribute('data-pt-no-translate')) return true;
            var tag = el.tagName;
            if (
                tag === 'SCRIPT' || tag === 'STYLE' || tag === 'NOSCRIPT' ||
                tag === 'TEXTAREA' || tag === 'CODE' || tag === 'PRE'
            ) {
                return true;
            }
            if (el.isContentEditable) return true;
            el = el.parentElement;
        }
        return false;
    }

    function processText(node, language) {
        if (!node || node.nodeType !== 3 || isSkipped(node)) return;
        if (!originalText) return;

        var original = originalText.get(node);
        var expected;

        if (original === undefined) {
            original = reverseValue(node.nodeValue);
            originalText.set(node, original);
            expected = renderValue(original, language);
        } else {
            expected = renderValue(original, language);
            // The page may have changed this text after translation. Only treat
            // it as a new source when it is not one of our own translations of
            // the stored original; otherwise switching languages would look
            // like an external edit.
            var englishForm = renderValue(original, 'en');
            var filipinoForm = renderValue(original, 'fil');
            if (
                node.nodeValue !== expected &&
                node.nodeValue !== englishForm &&
                node.nodeValue !== filipinoForm
            ) {
                original = reverseValue(node.nodeValue);
                originalText.set(node, original);
                expected = renderValue(original, language);
            }
        }

        if (node.nodeValue !== expected) {
            node.nodeValue = expected;
        }
    }

    function processAttributes(el, language) {
        if (!el || el.nodeType !== 1 || isSkipped(el)) return;
        if (!originalAttrs) return;

        var map = originalAttrs.get(el);
        if (!map) {
            map = {};
            originalAttrs.set(el, map);
        }

        ATTRS.forEach(function (attr) {
            if (!el.hasAttribute(attr)) return;

            var value = el.getAttribute(attr);
            var original = map[attr];
            var expected;

            if (original === undefined) {
                original = reverseValue(value);
                map[attr] = original;
                expected = renderValue(original, language);
            } else {
                expected = renderValue(original, language);
                var englishForm = renderValue(original, 'en');
                var filipinoForm = renderValue(original, 'fil');
                if (
                    value !== expected &&
                    value !== englishForm &&
                    value !== filipinoForm
                ) {
                    original = reverseValue(value);
                    map[attr] = original;
                    expected = renderValue(original, language);
                }
            }

            if (value !== expected) {
                el.setAttribute(attr, expected);
            }
        });
    }

    function processTitle(language) {
        if (originalTitle === null) originalTitle = document.title;
        document.title = renderValue(originalTitle, language);
    }

    function apply(root, language) {
        var target = root || document;
        var lang = language || current;

        processTitle(lang);

        if (target.nodeType === 1) {
            processAttributes(target, lang);
        }

        if (target.querySelectorAll) {
            Array.prototype.forEach.call(target.querySelectorAll('*'), function (el) {
                processAttributes(el, lang);
            });
        }

        if (!target.createTreeWalker) return;
        var walker = target.createTreeWalker(target, NodeFilter.SHOW_TEXT, {
            acceptNode: function (node) {
                return isSkipped(node)
                    ? NodeFilter.FILTER_REJECT
                    : NodeFilter.FILTER_ACCEPT;
            }
        });

        var textNode;
        while ((textNode = walker.nextNode())) {
            processText(textNode, lang);
        }
    }

    var observer = null;
    function installObserver() {
        if (observer || typeof MutationObserver !== 'function') return;
        observer = new MutationObserver(function (records) {
            records.forEach(function (record) {
                if (record.type === 'characterData') {
                    processText(record.target);
                    return;
                }
                if (record.type === 'attributes') {
                    if (ATTRS.indexOf(record.attributeName) !== -1) {
                        processAttributes(record.target);
                    }
                    return;
                }
                Array.prototype.forEach.call(record.addedNodes, function (node) {
                    if (node.nodeType === 3) {
                        processText(node);
                    } else if (node.nodeType === 1) {
                        apply(node);
                    }
                });
            });
        });

        observer.observe(document.documentElement, {
            childList: true,
            subtree: true,
            characterData: true,
            attributes: true,
            attributeFilter: ATTRS
        });
    }

    function injectStyles() {
        if (document.getElementById('pt-language-styles')) return;
        var style = document.createElement('style');
        style.id = 'pt-language-styles';
        style.textContent =
            '.pt-lang{position:relative;display:inline-flex;align-items:center;font-size:13px;line-height:1}' +
            '.pt-lang__button{display:inline-flex;align-items:center;gap:6px;padding:6px 8px;border:1px solid rgba(255,255,255,.35);border-radius:999px;background:rgba(0,0,0,.08);color:#fff;cursor:pointer;font:inherit;white-space:nowrap;transition:background .15s ease}' +
            '.pt-lang__button:hover,.pt-lang__button:focus-visible{background:rgba(0,0,0,.2);outline:none}' +
            '.pt-lang__button svg{width:16px;height:16px;flex:none}' +
            '.pt-lang__menu{position:absolute;right:0;top:calc(100% + 8px);z-index:80;min-width:158px;padding:6px;border:1px solid #dcfce7;border-radius:12px;background:#fff;box-shadow:0 14px 34px rgba(0,0,0,.18);color:#14532d}' +
            '.pt-lang__menu[hidden]{display:none}' +
            '.pt-lang__option{display:flex;align-items:center;gap:9px;width:100%;padding:9px 10px;border:0;border-radius:8px;background:transparent;color:inherit;cursor:pointer;font:inherit;text-align:left;white-space:nowrap}' +
            '.pt-lang__option:hover,.pt-lang__option[aria-selected="true"]{background:#dcfce7;color:#166534;font-weight:600}' +
            '.pt-lang__check{display:inline-block;width:14px;text-align:center}';
        document.head.appendChild(style);
    }

    function optionMarkup(code, label) {
        return '<button type="button" class="pt-lang__option" role="option" data-pt-lang-option="' + code + '" aria-selected="false">' +
            '<span class="pt-lang__check" data-pt-lang-check></span><span>' + label + '</span></button>';
    }

    function renderSwitcher() {
        var slot = document.querySelector('[data-pt-language-slot]');
        if (!slot) return;

        injectStyles();

        if (!slot.querySelector('.pt-lang')) {
            slot.innerHTML =
                '<div class="pt-lang" data-pt-no-translate>' +
                    '<button type="button" class="pt-lang__button" data-pt-lang-toggle aria-haspopup="listbox" aria-expanded="false" aria-label="Language">' +
                        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
                            '<circle cx="12" cy="12" r="9"></circle>' +
                            '<path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"></path>' +
                        '</svg>' +
                        '<span data-pt-lang-label>English</span>' +
                        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>' +
                    '</button>' +
                    '<div class="pt-lang__menu" role="listbox" data-pt-lang-menu hidden>' +
                        optionMarkup('fil', 'Filipino') +
                        optionMarkup('en', 'English') +
                    '</div>' +
                '</div>';

            var root = slot.querySelector('.pt-lang');
            var toggle = root.querySelector('[data-pt-lang-toggle]');
            var menu = root.querySelector('[data-pt-lang-menu]');

            function closeMenu() {
                menu.hidden = true;
                toggle.setAttribute('aria-expanded', 'false');
            }

            toggle.addEventListener('click', function (event) {
                event.stopPropagation();
                menu.hidden = !menu.hidden;
                toggle.setAttribute('aria-expanded', menu.hidden ? 'false' : 'true');
            });

            Array.prototype.forEach.call(root.querySelectorAll('[data-pt-lang-option]'), function (option) {
                option.addEventListener('click', function (event) {
                    event.stopPropagation();
                    setLanguage(option.getAttribute('data-pt-lang-option'));
                    closeMenu();
                });
            });

            document.addEventListener('click', function (event) {
                if (!root.contains(event.target)) closeMenu();
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') closeMenu();
            });
        }

        var label = slot.querySelector('[data-pt-lang-label]');
        if (label) {
            label.textContent = current === 'fil' ? 'Filipino' : 'English';
        }
        Array.prototype.forEach.call(slot.querySelectorAll('[data-pt-lang-option]'), function (option) {
            var selected = option.getAttribute('data-pt-lang-option') === current;
            option.setAttribute('aria-selected', selected ? 'true' : 'false');
            var check = option.querySelector('[data-pt-lang-check]');
            if (check) check.textContent = selected ? '\u2713' : '';
        });
    }

    function notifyServiceWorker() {
        if (!('serviceWorker' in navigator)) return;
        try {
            navigator.serviceWorker.ready.then(function (registration) {
                if (registration.active) {
                    registration.active.postMessage({ type: 'PT_LANGUAGE', language: current });
                }
            }).catch(function () {});
        } catch (e) {}
    }

    function setLanguage(language, options) {
        current = language === 'fil' ? 'fil' : 'en';
        var settings = options || {};

        if (settings.persist !== false) {
            try {
                localStorage.setItem(STORAGE_KEY, current);
            } catch (e) {}
            try {
                document.cookie = COOKIE_NAME + '=' + current +
                    ';path=/;max-age=31536000;SameSite=Lax';
            } catch (e) {}
        }

        document.documentElement.lang = current === 'fil' ? 'fil' : 'en';
        document.documentElement.setAttribute('data-pt-lang', current);

        apply(document, current);
        renderSwitcher();
        notifyServiceWorker();

        try {
            document.dispatchEvent(new CustomEvent(EVENT_NAME, { detail: { language: current } }));
        } catch (e) {}
    }

    window.PTLanguage = {
        get: function () { return current; },
        set: setLanguage,
        t: function (text) { return translateValue(text, current); },
        tr: function (text) { return translateValue(text, current); },
        apply: function (root) { apply(root, current); }
    };

    function boot() {
        setLanguage(readStoredLanguage(), { persist: false });
        installObserver();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }
}());
