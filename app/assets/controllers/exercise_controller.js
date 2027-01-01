import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['feedback', 'submit'];

    static values = {
        checkUrl: String,
        csrfToken: String,
        selectAnswerMessage: String,
        requestErrorMessage: String,
        networkErrorMessage: String,
    };

    select(event) {
        // Clear the previous selection
        this.element.querySelectorAll('.exercise-choice').forEach(choice => {
            choice.classList.remove('selected');
        });

        // Select the chosen answer
        event.currentTarget.classList.add('selected');

        // Store the answer
        this.selectedAnswer = event.currentTarget.dataset.exerciseChoiceValue.trim();

        // Reset the feedback
        this.feedbackTarget.textContent = '';
        this.feedbackTarget.classList.remove('is-correct', 'is-incorrect');
    }

    async check() {
        if (!this.selectedAnswer) {
            this.feedbackTarget.textContent = this.selectAnswerMessageValue;
            this.feedbackTarget.classList.add('is-incorrect');
            return;
        }

        this.submitTarget.disabled = true;
        this.feedbackTarget.textContent = '';
        this.feedbackTarget.classList.remove('is-correct', 'is-incorrect');

        try {
            const response = await fetch(this.checkUrlValue, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    answer: this.selectedAnswer,
                    _token: this.csrfTokenValue,
                }),
            });
            const result = await response.json();

            if (!response.ok) {
                this.feedbackTarget.textContent = result.message || this.requestErrorMessageValue;
                this.feedbackTarget.classList.add('is-incorrect');

                return;
            }

            this.feedbackTarget.textContent = result.message;

            if (result.correct) {
                if (result.explanation) {
                    this.feedbackTarget.textContent += ' '+result.explanation;
                }

                this.feedbackTarget.classList.add('is-correct');
                this.feedbackTarget.classList.remove('is-incorrect');
            } else {
                this.feedbackTarget.classList.add('is-incorrect');
                this.feedbackTarget.classList.remove('is-correct');
            }
        } catch {
            this.feedbackTarget.textContent = this.networkErrorMessageValue;
            this.feedbackTarget.classList.add('is-incorrect');
        } finally {
            this.submitTarget.disabled = false;
        }
    }
}
