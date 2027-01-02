import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['subject', 'course', 'courseField', 'newCourseField', 'noCoursesHelp', 'chooseExistingButton'];

    static values = {
        createCourse: String,
    };

    connect() {
        this.filterCourses();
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
            this.courseFieldTarget.hidden = true;
            this.newCourseFieldTarget.hidden = true;
            this.setEmptyCourseHelp(false);
            this.setChooseExistingButton(false);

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
