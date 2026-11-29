// Widget anti-robot ALTCHA du formulaire d'inscription (build « external » : workers déclarés ici, CSP stricte)
import '../vendor/altcha/fr-fr.js';
import '../vendor/altcha/altcha.min.js';

const worker = new URL('../vendor/altcha/sha.js', import.meta.url);
globalThis.$altcha.algorithms.set('SHA-256', () => new Worker(worker));
