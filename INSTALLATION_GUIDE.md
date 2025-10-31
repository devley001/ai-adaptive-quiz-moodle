# AI Quiz Generator - Installation & Usage Guide

## 🚀 Quick Installation

### Step 1: Install the Plugin
1. **Copy the plugin folder** to your Moodle installation:
   ```
   Copy: aiquizgen/
   To: moodle/blocks/aiquizgen/
   ```

2. **Or upload via Moodle admin**:
   - Go to Site administration → Plugins → Install plugins
   - Upload the aiquizgen.zip file
   - Follow the installation wizard

### Step 2: Configure API Key
1. Create a `.env` file in your **Moodle root directory** (same level as config.php):
   ```
   OPENAI_API_KEY=sk-proj-your-actual-api-key-here
   ```
   
2. **IMPORTANT**: Replace `sk-proj-your-actual-api-key-here` with your real OpenAI API key

### Step 3: Add Block to Course
1. Go to any course
2. Turn editing on
3. Click "Add a block"
4. Select "AI Adaptive Quiz Generator"
5. The block will appear in your course sidebar

## 🎯 How to Use

### Generating Quizzes
1. **Select question count**: Choose 5, 10, 15, or 20 questions
2. **Click "Generate Adaptive Quiz"**: Questions will be created based on your course content
3. **Take the quiz**: Answer all questions
4. **View results**: See detailed explanations and your score
5. **Download results**: Get a Word document with your quiz results

### Features
- ✅ **Adaptive difficulty**: Questions adjust to your ability level
- ✅ **Course-specific content**: Questions based on your actual course materials
- ✅ **Multiple question counts**: 5, 10, 15, 20, or more questions
- ✅ **Detailed explanations**: Learn from every question
- ✅ **Progress tracking**: Monitor your learning progress
- ✅ **Download results**: Export quiz results as Word documents

## 🔧 Troubleshooting

### "404 Not Found" Error
- **Cause**: Trying to access as `/mod/aiquizgen/` instead of using the block
- **Solution**: Add the block to your course, don't try to access it directly via URL

### "No questions generated"
- **Cause**: Missing or invalid OpenAI API key
- **Solution**: Check your `.env` file in Moodle root directory

### Block not appearing
- **Cause**: Plugin not properly installed
- **Solution**: 
  1. Check plugin is in `moodle/blocks/aiquizgen/`
  2. Visit Site administration → Notifications to complete installation
  3. Clear all caches

## 📁 File Structure
```
moodle/
├── blocks/
│   └── aiquizgen/           ← Plugin goes here
│       ├── block_aiquizgen.php
│       ├── version.php
│       ├── ajax.php
│       ├── view.php
│       └── ...
└── .env                     ← API key file goes here
```

## 🎓 Usage Tips

1. **Start small**: Begin with 5-10 questions to test the system
2. **Review explanations**: Read the detailed explanations to learn
3. **Track progress**: Your ability level improves as you answer correctly
4. **Course-specific**: Questions are generated from your actual course content
5. **Download results**: Save your quiz results for study reference

## 🔑 API Key Setup

### Getting an OpenAI API Key
1. Go to https://platform.openai.com/
2. Sign up or log in
3. Navigate to API Keys section
4. Create a new API key
5. Copy the key (starts with `sk-proj-` or `sk-`)

### Setting up the .env file
Create `.env` in your Moodle root:
```bash
# In your Moodle root directory (same level as config.php)
echo "OPENAI_API_KEY=your-actual-key-here" > .env
```

## ✅ Verification

Test your installation:
1. Add the block to a course
2. Select "5 Questions"
3. Click "Generate Adaptive Quiz"
4. You should see 5 questions generated
5. Complete the quiz and check results

If this works, your installation is successful! 🎉