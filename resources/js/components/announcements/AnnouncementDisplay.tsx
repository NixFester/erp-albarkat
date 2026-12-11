import { useState } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { XIcon } from '@phosphor-icons/react';

interface Announcement {
    id: number;
    title: string;
    content: string;
    is_active: boolean;
    created_at: string;
    updated_at: string;
    creator: {
        id: number;
        name: string;
    };
}

interface AnnouncementDisplayProps {
    announcements: Announcement[];
}

export default function AnnouncementDisplay({ announcements }: AnnouncementDisplayProps) {
    const [dismissedAnnouncements, setDismissedAnnouncements] = useState<number[]>([]);

    const handleDismiss = (announcementId: number) => {
        // Simply hide in UI, no server request
        setDismissedAnnouncements(prev => [...prev, announcementId]);
    };

    const visibleAnnouncements = announcements.filter(
        announcement => !dismissedAnnouncements.includes(announcement.id)
    );

    if (visibleAnnouncements.length === 0) {
        return null;
    }

    return (
        <div className="space-y-4 mb-6">
            {visibleAnnouncements.map((announcement) => (
                <Card key={announcement.id} className="border-l-4 border-l-yellow-500 bg-yellow-50 gap-0">
                    <CardHeader className="pb-2">
                        <div className="flex items-start justify-between">
                            <div>
                                <CardTitle className="text-lg text-yellow-800">
                                    {announcement.title}
                                </CardTitle>
                            </div>
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() => handleDismiss(announcement.id)}
                                className="text-yellow-600 hover:text-yellow-800 hover:bg-yellow-100"
                                title="Tutup pengumuman (akan muncul lagi setelah login ulang)"
                            >
                                <XIcon className="h-4 w-4" />
                            </Button>
                        </div>
                    </CardHeader>
                    <CardContent className="pt-0">
                        <div
                            className="prose prose-sm max-w-none text-yellow-800"
                            dangerouslySetInnerHTML={{ __html: announcement.content }}
                        />
                    </CardContent>
                </Card>
            ))}
        </div>
    );
}
