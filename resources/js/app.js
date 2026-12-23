import './bootstrap';
import { createApp } from 'vue';
import OrderForm from './components/OrderForm.vue';

const orderForm = document.getElementById('order-form');

if (orderForm) {
    const {
        menu,
        availability,
        itemAvailability,
        quantities,
        selectedDate,
        selectedSlot,
        minDate,
        maxDate,
        maxItems,
        maxQuantity,
        storeUrl,
        availabilityUrl,
        csrf,
    } = orderForm.dataset;

    createApp(OrderForm, {
        menuItems: JSON.parse(menu),
        availability: JSON.parse(availability),
        itemAvailability: itemAvailability ? JSON.parse(itemAvailability) : [],
        quantities: JSON.parse(quantities),
        selectedDate,
        selectedSlot,
        minDate,
        maxDate,
        maxItems: Number(maxItems),
        maxQuantity: Number(maxQuantity),
        storeUrl,
        availabilityUrl,
        csrfToken: csrf,
    }).mount(orderForm);
}

