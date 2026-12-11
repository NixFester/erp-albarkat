import { useEffect, useState } from 'react';

export default function Clock() {
    const [now, setNow] = useState(new Date());

    useEffect(() => {
        const interval = setInterval(() => setNow(new Date()), 1000);
        return () => clearInterval(interval);
    }, []);

    return (
        <div className="text-center text-sm space-y-2">
            <div className='text-8xl font-light'>{now.toLocaleTimeString('id-ID', {
                hour: '2-digit',
                minute: '2-digit',
                hour12: false,
            }).replaceAll('.', ':')}</div>
            <div className='text-2xl font-light'>{now.toLocaleDateString('id-ID', {
                dateStyle: 'full'
            })}</div>
        </div>
    );
}
