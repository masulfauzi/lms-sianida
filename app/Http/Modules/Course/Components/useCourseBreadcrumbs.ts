import { setLayoutProps } from '@inertiajs/vue3';
import CourseController from '@/actions/App/Http/Modules/Course/Controllers/CourseController';
import { index } from '@/routes/course';
import type { BreadcrumbItem } from '@/types';
import type { CourseSummary } from '@modules/Course/types';

/**
 * Breadcrumb "Course › {nama course} › {halaman}" untuk halaman di dalam satu course.
 */
export function useCourseBreadcrumbs(
    course: Pick<CourseSummary, 'id' | 'nama'>,
    extra?: BreadcrumbItem,
): void {
    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Course', href: index() },
            { title: course.nama, href: CourseController.show(course.id) },
            ...(extra ? [extra] : []),
        ],
    });
}
