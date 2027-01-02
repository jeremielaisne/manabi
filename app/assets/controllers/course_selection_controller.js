import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['subject', 'course', 'existingCourseField', 'createNewCourse', 'newCourseField'];

    connect() {
        this.filterCourses();
        this.toggleNewCourse();
    }

    filterCourses() {
        if (!this.hasSubjectTarget || !this.hasCourseTarget) {
            return;
        }

        const subjectId = this.subjectTarget.value;
        for (const option of this.courseTarget.options) {
            if (!option.dataset.subjectId) {
                continue;
            }

            const matches = subjectId !== '' && option.dataset.subjectId === subjectId;
            option.hidden = !matches;
            option.disabled = !matches;
            if (!matches && option.selected) {
                this.courseTarget.value = '';
            }
        }
    }

    toggleNewCourse() {
        if (!this.hasCreateNewCourseTarget || !this.hasNewCourseFieldTarget) {
            return;
        }

        const isCreating = this.createNewCourseTarget.checked;
        this.newCourseFieldTarget.hidden = !isCreating;
        if (this.hasExistingCourseFieldTarget) {
            this.existingCourseFieldTarget.hidden = isCreating;
        }
        if (this.hasCourseTarget) {
            if (isCreating) {
                this.courseTarget.value = '';
            }
        }
    }
}
