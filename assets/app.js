import './stimulus_bootstrap.js';
/*
 * Welcome to your app's main JavaScript file!
 *
 * This file will be included onto the page via the importmap() Twig function,
 * which should already be in your base.html.twig.
 */
import './styles/app.css';

const factPanel = document.querySelector('[data-facts]');

if (factPanel) {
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
}

console.log('This log comes from assets/app.js - welcome to AssetMapper! 🎉');
