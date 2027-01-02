import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = [
        'subject',
        'course',
        'courseField',
        'newCourseField',
        'newCourseTitle',
        'noCoursesHelp',
        'chooseExistingButton',
        'submitButton',
        'submitLabel',
        'spinner',
        'loadingStatus',
    ];

    static values = {
        createCourse: String,
    };

    connect() {
        this.filterCourses();
        this.handlePageShow = this.resetSubmissionState.bind(this);
        window.addEventListener('pageshow', this.handlePageShow);
    }

    disconnect() {
        window.removeEventListener('pageshow', this.handlePageShow);
    }

    filterCourses() {
        if (!this.hasCourseTarget) {
            return;
        }

        const hasSubjectTarget = this.hasSubjectTarget;
        const subjectId = hasSubjectTarget ? this.subjectTarget.value : '';
        const hasSubject = !hasSubjectTarget || subjectId !== '';
        const availableCourses = [];

        for (const option of this.courseTarget.options) {
            if (option.dataset.createNewCourse) {
                option.hidden = !hasSubject;
                option.disabled = !hasSubject;
                continue;
            }

            if (!option.dataset.subjectId) {
                continue;
            }

            const matches = hasSubject && (!hasSubjectTarget || option.dataset.subjectId === subjectId);
            option.hidden = !matches;
            option.disabled = !matches;
            if (matches) {
                availableCourses.push(option);
            } else if (option.selected) {
                this.courseTarget.value = '';
            }
        }

        if (!hasSubject) {
            this.courseTarget.value = '';
            this.courseFieldTarget.hidden = false;
            this.newCourseFieldTarget.hidden = true;
            this.setEmptyCourseHelp(false);
            this.setChooseExistingButton(false);
            this.updateSubmitState();

            return;
        }

        if (0 === availableCourses.length) {
            this.courseTarget.value = this.createCourseValue;
        }

        this.updateSelectionDisplay(availableCourses.length);
    }

    selectionChanged() {
        this.updateSelectionDisplay(this.availableCourseCount());
    }

    chooseExisting() {
        if (0 === this.availableCourseCount()) {
            return;
        }

        this.courseTarget.value = '';
        this.updateSelectionDisplay(this.availableCourseCount());
    }

    updateSelectionDisplay(availableCourseCount) {
        const creatingCourse = this.courseTarget.value === this.createCourseValue;
        const noExistingCourses = 0 === availableCourseCount;

        this.courseFieldTarget.hidden = creatingCourse || noExistingCourses;
        this.newCourseFieldTarget.hidden = !creatingCourse && !noExistingCourses;
        this.setEmptyCourseHelp(noExistingCourses);
        this.setChooseExistingButton(creatingCourse && !noExistingCourses);
        this.updateSubmitState();
    }

    updateSubmitState() {
        if (!this.hasSubmitButtonTarget || 'true' === this.element.dataset.submitting) {
            return;
        }

        const hasSubject = !this.hasSubjectTarget || '' !== this.subjectTarget.value;
        const creatingCourse = hasSubject && (
            this.courseTarget.value === this.createCourseValue
            || 0 === this.availableCourseCount()
        );

        this.courseTarget.required = hasSubject;
        if (this.hasNewCourseTitleTarget) {
            this.newCourseTitleTarget.required = creatingCourse;
        }

        this.submitButtonTarget.disabled = !this.element.checkValidity();
    }

    startSubmission(event) {
        if (!this.hasSubmitButtonTarget) {
            return;
        }

        if (!this.element.checkValidity()) {
            event.preventDefault();
            this.updateSubmitState();

            return;
        }

        this.element.dataset.submitting = 'true';
        this.element.setAttribute('aria-busy', 'true');
        this.submitLabelTarget.textContent = this.submitLabelTarget.dataset.loadingLabel;
        this.loadingStatusTarget.textContent = this.submitLabelTarget.textContent;
        this.spinnerTarget.hidden = false;

        for (const button of this.element.querySelectorAll('button, input[type="submit"]')) {
            button.dataset.disabledBeforeSubmit = String(button.disabled);
            button.disabled = true;
        }
    }

    resetSubmissionState() {
        if (!this.hasSubmitButtonTarget) {
            return;
        }

        this.element.dataset.submitting = 'false';
        this.element.setAttribute('aria-busy', 'false');
        this.submitLabelTarget.textContent = this.submitLabelTarget.dataset.defaultLabel;
        this.loadingStatusTarget.textContent = '';
        this.spinnerTarget.hidden = true;

        for (const button of this.element.querySelectorAll('button, input[type="submit"]')) {
            if (undefined !== button.dataset.disabledBeforeSubmit) {
                button.disabled = 'true' === button.dataset.disabledBeforeSubmit;
                delete button.dataset.disabledBeforeSubmit;
            }
        }

        this.updateSubmitState();
    }

    availableCourseCount() {
        return Array.from(this.courseTarget.options)
            .filter(option => option.dataset.subjectId && !option.hidden)
            .length;
    }

    setEmptyCourseHelp(isVisible) {
        if (this.hasNoCoursesHelpTarget) {
            this.noCoursesHelpTarget.hidden = !isVisible;
        }
    }

    setChooseExistingButton(isVisible) {
        if (this.hasChooseExistingButtonTarget) {
            this.chooseExistingButtonTarget.hidden = !isVisible;
        }
    }
}
