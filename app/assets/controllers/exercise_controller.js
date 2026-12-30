import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['feedback'];

    static values = {
        correctAnswer: Array,
        explanation: String,
    };

    select(event) {
        // Clear the previous selection
        this.element.querySelectorAll('.exercise-choice').forEach(choice => {
            choice.classList.remove('selected');
        });

        // Select the chosen answer
        event.currentTarget.classList.add('selected');

        // Store the answer
        this.selectedAnswer = event.currentTarget.textContent.trim();

        // Reset the feedback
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