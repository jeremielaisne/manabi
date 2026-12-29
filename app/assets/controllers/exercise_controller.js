import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['feedback'];

    static values = {
        correctAnswer: Array,
        explanation: String,
    };

    select(event) {
        // Retirer la sélection précédente
        this.element.querySelectorAll('.exercise-choice').forEach(choice => {
            choice.classList.remove('selected');
        });

        // Sélectionner la réponse choisie
        event.currentTarget.classList.add('selected');

        // Mémoriser la réponse
        this.selectedAnswer = event.currentTarget.textContent.trim();

        // Réinitialiser le feedback
        this.feedbackTarget.textContent = '';
        this.feedbackTarget.classList.remove('is-correct', 'is-incorrect');
    }

    check() {
        if (!this.selectedAnswer) {
            this.feedbackTarget.textContent = 'Sélectionne une réponse avant de vérifier.';
            this.feedbackTarget.classList.add('is-incorrect');
            return;
        }

        const isCorrect = this.correctAnswerValue.includes(this.selectedAnswer);

        if (isCorrect) {
            this.feedbackTarget.textContent = `Bonne réponse ! 🎉 ${this.explanationValue}`;
            this.feedbackTarget.classList.add('is-correct');
            this.feedbackTarget.classList.remove('is-incorrect');
        } else {
            this.feedbackTarget.textContent = 'Ce n’est pas la bonne réponse. Réessaie !';
            this.feedbackTarget.classList.add('is-incorrect');
            this.feedbackTarget.classList.remove('is-correct');
        }
    }
}