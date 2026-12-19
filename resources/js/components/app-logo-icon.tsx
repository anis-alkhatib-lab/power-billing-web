import type { SVGAttributes } from 'react';

export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            {...props}
            viewBox="0 0 40 40"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
        >
            <path
                fillRule="evenodd"
                clipRule="evenodd"
                d="M3 8h8c6 0 9 3 9 8s-3 8-9 8H8v8H3V8zm5 5v6h3c3 0 4-1 4-3s-1-3-4-3H8zm15-5h7c6 0 9 2 9 6 0 3-1 5-4 6 3 1 5 3 5 6 0 4-3 6-9 6h-8V8zm5 5v5h2c3 0 4-1 4-3 0-1-1-2-4-2h-2zm0 10v5h3c3 0 4-1 4-3 0-1-1-2-4-2h-3z"
            />
        </svg>
    );
}
