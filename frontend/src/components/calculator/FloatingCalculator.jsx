import { useReducer } from "react";
import { Calculator } from "lucide-react";
import FloatingTool from "../floating/FloatingTool";
import { calculatorReducer, initialCalculator } from "./calculator-engine.mjs";
import "./calculator.css";

const keys = ["AC", "±", "%", "÷", "7", "8", "9", "×", "4", "5", "6", "−", "1", "2", "3", "+", "⌫", "0", ".", "="];
const shortcuts = { Enter: "=", Backspace: "⌫", Delete: "AC", "-": "−", "*": "×", "/": "÷" };
const labels = { "⌫": "Backspace", "±": "Toggle sign", AC: "Clear", "=": "Equals", "÷": "Divide", "×": "Multiply", "−": "Subtract", "+": "Add" };

export default function FloatingCalculator() {
  const [state, dispatch] = useReducer(calculatorReducer, undefined, initialCalculator);
  function keyboard(event) {
    if (event.key === "Enter" && event.target.closest("button")) return;
    const key = shortcuts[event.key] || event.key;
    if (keys.includes(key)) { event.preventDefault(); dispatch(key); }
  }
  return (
    <FloatingTool tool="calculator" icon={Calculator} label="Calculator" onKeyDown={keyboard}>
      <div className="calculator-pad">
        <div className="calculator-expression">{state.stored != null ? state.stored + " " + state.operator : "Keyboard supported"}</div>
        <output className="calculator-display" aria-live="polite">{state.display}</output>
        <div className="calculator-keys">
          {keys.map((key, index) => <button type="button" key={key} aria-label={labels[key] || key}
            className={index % 4 === 3 ? "calculator-operator" : index < 3 ? "calculator-utility" : undefined}
            onClick={() => dispatch(key)}>{key}</button>)}
        </div>
      </div>
    </FloatingTool>
  );
}
