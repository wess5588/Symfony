import './stimulus_bootstrap.js';
/*
 * Welcome to your app's main JavaScript file!
 *
 * This file will be included onto the page via the importmap() Twig function,
 * which should already be in your base.html.twig.
 */
import './styles/app.css';

const initHealthFacts = () => {
    const factPanel = document.querySelector('[data-facts]');
    if (!factPanel || factPanel.dataset.factsBound === '1') {
        return;
    }
    factPanel.dataset.factsBound = '1';

    const facts = JSON.parse(factPanel.dataset.facts);
    const text = factPanel.querySelector('.pc-fact-text');
    const source = factPanel.querySelector('.pc-fact-source');
    const nextButton = factPanel.querySelector('.pc-fact-next');
    let currentFact = 0;

    const showNextFact = () => {
        let nextFact = currentFact;
        while (facts.length > 1 && nextFact === currentFact) {
            nextFact = Math.floor(Math.random() * facts.length);
        }
        currentFact = nextFact;
        text.textContent = facts[currentFact].text;
        source.href = facts[currentFact].url;
        source.textContent = `Source : ${facts[currentFact].source}`;
    };

    nextButton?.addEventListener('click', showNextFact);
    if (facts.length > 1) {
        window.setInterval(showNextFact, 9000);
    }
};

const initAppointmentPraticienFilter = () => {
    const container = document.querySelector('[data-available-praticiens-url]');
    const serviceSelect = document.getElementById('rendez_vous_service');
    const praticienSelect = document.getElementById('rendez_vous_praticien');

    if (!container || !serviceSelect || !praticienSelect || serviceSelect.dataset.bound === '1') {
        return;
    }
    serviceSelect.dataset.bound = '1';

    const endpoint = container.dataset.availablePraticiensUrl;
    const selectedPraticien = praticienSelect.value;

    const setPlaceholder = (text) => {
        praticienSelect.replaceChildren();
        const opt = document.createElement('option');
        opt.value = '';
        opt.textContent = text;
        praticienSelect.appendChild(opt);
    };

    const refreshPraticiens = async (preserveSelection = false) => {
        const serviceId = serviceSelect.value;

        if (!serviceId) {
            setPlaceholder('Choisir d’abord un service');
            return;
        }

        setPlaceholder('Chargement des praticiens...');

        const url = new URL(endpoint, window.location.origin);
        url.searchParams.set('serviceId', serviceId);

        try {
            const response = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) {
                throw new Error('Network error');
            }

            const doctors = await response.json();
            if (!Array.isArray(doctors) || doctors.length === 0) {
                setPlaceholder('Aucun praticien disponible pour ce service');
                return;
            }

            setPlaceholder('Choisir un praticien');
            for (const doc of doctors) {
                const option = document.createElement('option');
                option.value = doc.id;
                option.textContent = doc.label;
                if (preserveSelection && String(doc.id) === selectedPraticien) {
                    option.selected = true;
                }
                praticienSelect.appendChild(option);
            }
        } catch (err) {
            setPlaceholder('Impossible de charger les praticiens. Actualisez la page.');
        }
    };

    serviceSelect.addEventListener('change', () => refreshPraticiens(false));
    refreshPraticiens(true);
};

const initPageScripts = () => {
    initHealthFacts();
    initAppointmentPraticienFilter();
};

document.addEventListener('DOMContentLoaded', initPageScripts);
document.addEventListener('turbo:load', initPageScripts);
