import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import { PrepMaterials } from '@/components/membership/prep-materials';
import type { PrepMaterial } from '@/components/membership/prep-materials';
import { studyMaterials } from '@/routes/membership';

/**
 * Study materials (2026-12-29): the guides, readings and videos OASIS
 * publishes for the membership exam, open to members at any time.
 */
export default function StudyMaterials({
    materials,
}: {
    materials: PrepMaterial[];
}) {
    return (
        <>
            <Head title="Study materials" />
            <div className="w-full max-w-5xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Study materials"
                    description="Guides, readings and videos from OASIS on research methods and each research area. They are the same ones applicants use to prepare for the membership exam."
                />
                <PrepMaterials
                    materials={materials}
                    title={
                        materials.length === 1
                            ? '1 material'
                            : `${materials.length} materials`
                    }
                />
            </div>
        </>
    );
}

StudyMaterials.layout = {
    breadcrumbs: [{ title: 'Study materials', href: studyMaterials() }],
};
