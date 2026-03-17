import '@testing-library/jest-dom';

// cmdk (used by shadcn Command) requires ResizeObserver and scrollIntoView which jsdom doesn't implement
global.ResizeObserver = class ResizeObserver {
    observe() {}
    unobserve() {}
    disconnect() {}
};

Element.prototype.scrollIntoView = () => {};

// Radix UI Select requires Pointer Events API which jsdom doesn't implement
Element.prototype.hasPointerCapture = () => false;
Element.prototype.setPointerCapture = () => {};
Element.prototype.releasePointerCapture = () => {};
