import { Breadcrumbs } from '@/components/breadcrumbs';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { type BreadcrumbItem as BreadcrumbItemType } from '@/types';
import { useEffect, useState } from 'react';
import { Clock } from 'lucide-react';

// Component to display current date and time
function CurrentTime() {
    const [currentDateTime, setCurrentDateTime] = useState<{time: string, date: string}>({
        time: '',
        date: ''
    });
    
    useEffect(() => {
        // Function to format and update the time and date
        const updateDateTime = () => {
            const now = new Date();
            
            // Format time (24-hour format)
            const formattedTime = now.toLocaleTimeString('id-ID', {
                hour: '2-digit',
                minute: '2-digit',
                hour12: false
            });
            
            // Format date (DD MMMM YYYY)
            const formattedDate = now.toLocaleDateString('id-ID', {
                day: 'numeric',
                month: 'long',
                year: 'numeric'
            });
            
            setCurrentDateTime({
                time: formattedTime,
                date: formattedDate
            });
        };
        
        // Update immediately
        updateDateTime();
        
        // Set up interval to update every minute
        const intervalId = setInterval(updateDateTime, 60000);
        
        // Clear interval on component unmount
        return () => clearInterval(intervalId);
    }, []);
    
    return (
        <div className="flex items-center gap-3 text-foreground">
            <Clock className="size-4" />
            <div className="flex flex-col items-end">
                <span className="text-sm font-medium">{currentDateTime.time}</span>
                <span className="text-xs">{currentDateTime.date}</span>
            </div>
        </div>
    );
}

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    return (
        <header className="flex h-16 shrink-0 items-center justify-between gap-2 border-b border-sidebar-border/50 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <CurrentTime />
        </header>
    );
}
